<?php
declare(strict_types=1);

/** Session-based CSRF middleware. Call handle() before routing requests. */
final class CsrfMiddleware
{
	private const TOKEN_KEY = '_csrf_token';
	private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

	public static function handle(): void
	{
		self::startSession();
		$token = self::token();
		$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

		if (in_array($method, self::SAFE_METHODS, true)) {
			return;
		}

		$provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST[self::TOKEN_KEY] ?? '');
		if (!is_string($provided) || !hash_equals($token, $provided)) {
			http_response_code(403);
			header('Content-Type: application/json; charset=utf-8');
			echo json_encode(['error' => 'CSRF token validation failed']);
			exit;
		}
	}

	/** Return this value in forms or clients for unsafe requests. */
	public static function token(): string
	{
		self::startSession();
		if (!isset($_SESSION[self::TOKEN_KEY]) || !is_string($_SESSION[self::TOKEN_KEY])) {
			$_SESSION[self::TOKEN_KEY] = bin2hex(random_bytes(32));
		}

		return $_SESSION[self::TOKEN_KEY];
	}

	private static function startSession(): void
	{
		if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
			throw new RuntimeException('Unable to start session');
		}
	}
}
