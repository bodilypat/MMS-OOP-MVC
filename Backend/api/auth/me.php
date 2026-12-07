
<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../helpers/auth_api.php';

authMethod('GET');

if (!function_exists('authRequireUser')) {
    function authRequireUser(): array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        $user = $_SESSION['user'] ?? null;
        if (!is_array($user) || !isset($user['id'], $user['full_name'], $user['email'], $user['role'])) {
            authJson(401, [
                'success' => false,
                'message' => 'Authentication required.'
            ]);
            throw new RuntimeException('Authentication required.');
        }

        return $user;
    }
}

try {
    $user = authRequireUser();

    authJson(200, [
        'success' => true,
        'data' => [
            'user' => [
                'id' => (int) $user['id'],
                'full_name' => $user['full_name'],
                'email' => $user['email'],
                'role' => $user['role']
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
