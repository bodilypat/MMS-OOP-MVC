<!-- 
  OOP-MVC Medical Management System
  Basic fixed-window API rate limiter.
  Configure with RATE_LIMIT_MAX_REQUESTS, RATE_LIMIT_WINDOW_SECONDS, and
  RATE_LIMIT_STORAGE_DIR environment variables.
-->

<?php

declare(strict_types=1);

if (!function_exists('medical_api_rate_limit')) {
	function medical_api_rate_limit(): void
	{
		$maxRequests = filter_var(getenv('RATE_LIMIT_MAX_REQUESTS') ?: '60', FILTER_VALIDATE_INT);
		$windowSeconds = filter_var(getenv('RATE_LIMIT_WINDOW_SECONDS') ?: '60', FILTER_VALIDATE_INT);

		if ($maxRequests === false || $maxRequests < 1 || $windowSeconds === false || $windowSeconds < 1) {
			if (PHP_SAPI !== 'cli') {
				http_response_code(500);
				header('Content-Type: application/json; charset=utf-8');
			}
			echo json_encode(['error' => 'Rate limiter configuration error']);
			exit;
		}

		// REMOTE_ADDR is used intentionally. Forwarded headers must only be
		// trusted when configured by a separately managed trusted proxy.
		$clientIp = trim((string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown')) ?: 'unknown';
		$bucket = hash('sha256', $clientIp);
		$storageDir = (string) (getenv('RATE_LIMIT_STORAGE_DIR') ?: sys_get_temp_dir() . '/medical-api-rate-limit');

		if (!is_dir($storageDir) && !@mkdir($storageDir, 0700, true) && !is_dir($storageDir)) {
			rate_limit_unavailable();
		}

		if (!is_writable($storageDir)) {
			rate_limit_unavailable();
		}

		$file = rtrim($storageDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $bucket . '.json';
		$handle = @fopen($file, 'c+');
		if ($handle === false || !flock($handle, LOCK_EX)) {
			if (is_resource($handle)) {
				fclose($handle);
			}
			rate_limit_unavailable();
		}

		$now = time();
		rewind($handle);
		$contents = (string) stream_get_contents($handle);
		$storedState = $contents !== '' ? json_decode($contents, true) : null;

		$start = is_array($storedState) && isset($storedState['start']) ? (int) $storedState['start'] : 0;
		$count = is_array($storedState) && isset($storedState['count']) ? (int) $storedState['count'] : 0;
		$count = max(0, $count);

		if ($start < 1 || $now >= $start + $windowSeconds) {
			$start = $now;
			$count = 0;
		}

		$count++;
		$allowed = $count <= $maxRequests;
		$retryAfter = max(1, $start + $windowSeconds - $now);
		$payload = json_encode(['start' => $start, 'count' => $count], JSON_UNESCAPED_SLASHES);

		if ($payload === false) {
			flock($handle, LOCK_UN);
			fclose($handle);
			rate_limit_unavailable();
		}

		rewind($handle);
		if (!ftruncate($handle, 0) || fwrite($handle, $payload) === false || !fflush($handle)) {
			flock($handle, LOCK_UN);
			fclose($handle);
			rate_limit_unavailable();
		}

		flock($handle, LOCK_UN);
		fclose($handle);

		if (PHP_SAPI !== 'cli') {
			header('X-RateLimit-Limit: ' . $maxRequests);
			header('X-RateLimit-Remaining: ' . max(0, $maxRequests - $count));
			header('X-RateLimit-Reset: ' . ($start + $windowSeconds));
		}

		if (!$allowed) {
			if (PHP_SAPI !== 'cli') {
				http_response_code(429);
				header('Content-Type: application/json; charset=utf-8');
				header('Retry-After: ' . $retryAfter);
			}
			echo json_encode(['error' => 'Too many requests. Please try again later.']);
			exit;
		}
	}
}

if (!function_exists('rate_limit_unavailable')) {
	function rate_limit_unavailable(): void
	{
		if (PHP_SAPI !== 'cli') {
			http_response_code(503);
			header('Content-Type: application/json; charset=utf-8');
		}
		echo json_encode(['error' => 'Request protection is temporarily unavailable']);
		exit;
	}
}

medical_api_rate_limit();
