<?php
/**
 * OOP-MVC Medical Management System
 * Staff account information API endpoint.
 *
 * Method: GET
 */
declare(strict_types=1);

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../helpers/auth_api.php';

// Define local fallbacks so this endpoint remains usable even if the helper
// has not been loaded by an incomplete PHP runtime or editor index.
if (!function_exists('authJson')) {
    function authJson(int $status, array $payload): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    }
}

if (!function_exists('authMethod')) {
    function authMethod(string $method): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== strtoupper($method)) {
            authJson(405, [
                'success' => false,
                'message' => 'Method not allowed.'
            ]);
            exit;
        }
    }
}

if (!function_exists('authNewCsrfToken')) {
    function authNewCsrfToken(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('authRequireUser')) {
    function authRequireUser(): array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        $user = $_SESSION['user'] ?? $_SESSION['auth_user'] ?? null;
        if (!is_array($user)) {
            authJson(401, [
                'success' => false,
                'message' => 'Authentication required.'
            ]);
            exit;
        }

        return $user;
    }
}

authMethod('GET');

try {
    $user = authRequireUser();

    $id = filter_var($user['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($id === false || $id === null) {
        authJson(401, [
            'success' => false,
            'message' => 'Authentication required.'
        ]);
        return;
    }

    $requiredFields = ['full_name', 'email', 'role'];
    foreach ($requiredFields as $field) {
        if (!isset($user[$field]) || $user[$field] === '') {
            authJson(401, [
                'success' => false,
                'message' => 'Authentication required.'
            ]);
            return;
        }
    }

    authJson(200, [
        'success' => true,
        'data' => [
            'user' => [
                'id' => $id,
                'full_name' => (string) $user['full_name'],
                'email' => (string) $user['email'],
                'role' => (string) $user['role']
            ],
            'csrf_token' => authNewCsrfToken()
        ]
    ]);
} catch (Throwable $e) {
    error_log('Auth me error: ' . $e->getMessage());

    authJson(500, [
        'success' => false,
        'message' => 'Unable to retrieve account information.'
    ]);
}
