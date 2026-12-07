<?php
declare(strict_types=1);

/** Require a valid authenticated session; optionally restrict access by role. */
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start([
        'cookie_httponly' => true,
        'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'cookie_samesite' => 'Lax',
        'use_strict_mode' => true,
    ]);
}

function requireAuth(array $allowedRoles = []): array
{
    $user = $_SESSION['user'] ?? null;
    $id = is_array($user) ? filter_var($user['id'] ?? null, FILTER_VALIDATE_INT) : false;

    if (!is_array($user) || $id === false || $id < 1) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Authentication required']);
        exit;
    }

    if ($allowedRoles !== [] && !in_array($user['role'] ?? null, $allowedRoles, true)) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Access denied']);
        exit;
    }

    return $user;
}