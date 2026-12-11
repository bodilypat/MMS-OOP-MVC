<?php
/**
 * OOP-MVC Medical Management System
 * Login API endpoint
 * Method: POST
 * Required fields: email, password
 * Returns: JSON with success status, user data, and CSRF token on success
 */
declare(strict_types=1);

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../helpers/auth_api.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

// Local fallbacks keep the endpoint usable if the shared helper is unavailable.
if (!function_exists('authMethod')) {
    function authMethod(string $method): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== strtoupper($method)) {
            authJson(405, [
                'success' => false,
                'message' => 'Method not allowed.'
            ]);
        }
    }
}

if (!function_exists('authInput')) {
    function authInput(): array
    {
        $raw = file_get_contents('php://input');
        $json = is_string($raw) ? json_decode($raw, true) : null;

        if (is_array($json)) {
            return $json;
        }

        return $_POST;
    }
}

if (!function_exists('authEmail')) {
    function authEmail(string $email): string
    {
        $email = strtolower(trim($email));

        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            authJson(422, [
                'success' => false,
                'message' => 'Email or password is invalid.'
            ]);
        }

        return $email;
    }
}

if (!function_exists('authJson')) {
    function authJson(int $status, array $payload): void
    {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
}

if (!function_exists('authDb')) {
    function authDb(): PDO
    {
        foreach (['pdo', 'db', 'database'] as $name) {
            if (isset($GLOBALS[$name]) && $GLOBALS[$name] instanceof PDO) {
                return $GLOBALS[$name];
            }
        }

        throw new RuntimeException('Database connection is unavailable.');
    }
}

if (!function_exists('authStartSession')) {
    function authStartSession(): void
    {
        if (session_status() !== PHP_SESSION_NONE) {
            return;
        }

        $secure = (
            (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
            (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
        );

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax'
        ]);

        if (!session_start()) {
            throw new RuntimeException('Unable to start session.');
        }
    }
}

if (!function_exists('authNewCsrfToken')) {
    function authNewCsrfToken(): string
    {
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }
}

authMethod('POST');
$data = authInput();

$email = authEmail((string) ($data['email'] ?? ''));
$password = $data['password'] ?? '';

if (!is_string($password) || $password === '' || strlen($password) > 1024) {
    authJson(422, [
        'success' => false,
        'message' => 'Email or password is invalid.'
    ]);
}

try {
    $stmt = authDb()->prepare(
        'SELECT id, full_name, email, password_hash, role, status
         FROM users
         WHERE email = :email
         LIMIT 1'
    );

    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    $passwordValid = $user
        ? password_verify($password, (string) $user['password_hash'])
        : false;

    if (!$user || !$passwordValid || $user['status'] !== 'active') {
        authJson(401, [
            'success' => false,
            'message' => 'Invalid email or password.'
        ]);
    }

    authStartSession();

    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Session rotation failed.');
    }

    $_SESSION = [
        'user_id' => (int) $user['id'],
        'role' => (string) $user['role'],
        'authenticated_at' => time()
    ];

    $csrfToken = authNewCsrfToken();

    authJson(200, [
        'success' => true,
        'message' => 'Login successful.',
        'data' => [
            'user' => [
                'id' => (int) $user['id'],
                'full_name' => $user['full_name'],
                'email' => $user['email'],
                'role' => $user['role']
            ],
            'csrf_token' => $csrfToken
        ]
    ]);
} catch (PDOException $e) {
    error_log('Auth login database error: ' . $e->getMessage());

    authJson(500, [
        'success' => false,
        'message' => 'Unable to sign in at this time.'
    ]);
} catch (Throwable $e) {
    error_log('Auth login error: ' . $e->getMessage());

    authJson(500, [
        'success' => false,
        'message' => 'Unable to sign in at this time.'
    ]);
}
