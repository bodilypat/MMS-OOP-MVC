<?php
/**
 * Basic fixed-window API rate limiter. Include this file near the start of
 * the request lifecycle; requests over the limit receive HTTP 429 and exit.
 * Configure with RATE_LIMIT_MAX_REQUESTS, RATE_LIMIT_WINDOW_SECONDS, and
 * RATE_LIMIT_STORAGE_DIR environment variables.
 */

declare(strict_types=1);

function medical_api_rate_limit(): void
{
	$maxRequests = filter_var(getenv('RATE_LIMIT_MAX_REQUESTS') ?: '60', FILTER_VALIDATE_INT);
	$windowSeconds = filter_var(getenv('RATE_LIMIT_WINDOW_SECONDS') ?: '60', FILTER_VALIDATE_INT);

	if ($maxRequests === false || $maxRequests < 1 || $windowSeconds === false || $windowSeconds < 1) {
		http_response_code(500);
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(['error' => 'Rate limiter configuration error']);
		exit;
	}

	// REMOTE_ADDR is used intentionally: do not trust forwarded headers unless
	// they are set by a separately configured, trusted reverse proxy.
	$clientIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
	$bucket = hash('sha256', $clientIp);
	$storageDir = getenv('RATE_LIMIT_STORAGE_DIR') ?: sys_get_temp_dir() . '/medical-api-rate-limit';

	if (!is_dir($storageDir) && !@mkdir($storageDir, 0700, true) && !is_dir($storageDir)) {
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
	$state = json_decode((string) stream_get_contents($handle), true);
	if (!is_array($state) || !isset($state['start'], $state['count']) || $now >= (int) $state['start'] + $windowSeconds) {
		$state = ['start' => $now, 'count' => 0];
	}

	$state['count']++;
	$allowed = $state['count'] <= $maxRequests;
	$retryAfter = max(1, (int) $state['start'] + $windowSeconds - $now);

	rewind($handle);
	ftruncate($handle, 0);
	fwrite($handle, json_encode($state));
	fflush($handle);
	flock($handle, LOCK_UN);
	fclose($handle);

	header('X-RateLimit-Limit: ' . $maxRequests);
	header('X-RateLimit-Remaining: ' . max(0, $maxRequests - (int) $state['count']));
	header('X-RateLimit-Reset: ' . ((int) $state['start'] + $windowSeconds));

	if (!$allowed) {
		http_response_code(429);
		header('Content-Type: application/json; charset=utf-8');
		header('Retry-After: ' . $retryAfter);
		echo json_encode(['error' => 'Too many requests. Please try again later.']);
		exit;
	}
}

function rate_limit_unavailable(): void
{
	http_response_code(503);
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode(['error' => 'Request protection is temporarily unavailable']);
	exit;
}

medical_api_rate_limit();
