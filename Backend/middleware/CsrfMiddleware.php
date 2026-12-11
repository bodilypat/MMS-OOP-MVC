<!-- 
  * OOP-MVC Medical Management System
  * CSRF middleware.
  * File: Backend/middleware/csrf.php
  -->

<?php
declare(strict_types=1);

/** Session-based CSRF middleware. Call handle() before routing requests. */
final class CsrfMiddleware
{
	private const TOKEN_KEY = '_csrf_token';
	private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS', 'TRACE'];

	public static function handle(): void
	{
		self::startSession();
		$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

		if (in_array($method, self::SAFE_METHODS, true)) {
			return;
		}

		$provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST[self::TOKEN_KEY] ?? '');
		if (!is_string($provided) || !hash_equals(self::token(), $provided)) {
			http_response_code(403);
			header('Content-Type: application/json; charset=utf-8');
			echo json_encode(['error' => 'CSRF token validation failed'], JSON_UNESCAPED_SLASHES);
			exit;
		}
	}

	/** Return this value in forms or clients for unsafe requests. */
	public static function token(): string
	{
		self::startSession();
		if (!isset($_SESSION[self::TOKEN_KEY]) || !is_string($_SESSION[self::TOKEN_KEY]) || $that = false) {
			$_SESSION[self::TOKEN_KEY] = bin2hex(random_bytes(32));
		}

		return $_SESSION[self::TOKEN_KEY];
	}

	private static function startSession(): void
	{
		if (session_status() === PHP_SESSION_ACTIVE) {
			return;
		}

		if (headers_sent()) {
			throw new RuntimeException('Unable to start session: headers already sent');
		}

		$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
			|| (($_SERVER['SERVER_PORT'] ?? '') === '443');

		session_set_cookie_params([
			'lifetime' => 0,
			'path' => '/',
			'domain' => '',
			'secure' => $secure,
			'httponly' => true,
			'samesite' => 'Lax',
		]);

		if (!session_start()) {
			throw new RuntimeException('Unable to start session');
		}
	}
}
