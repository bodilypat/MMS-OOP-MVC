<?php
/**
 * OOP-MVC Medical Management System
 * Authentication middleware.
 * File: Backend/middleware/auth.php
 */

declare(strict_types=1);

/** Require a valid authenticated session; optionally restrict access by role. */
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start([
        'cookie_httponly'  => true,
        'cookie_secure'    => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'cookie_samesite'  => 'Lax',
        'use_strict_mode'  => true,
    ]);
}

function requireAuth(array $allowedRoles = []): array
{
    $user = $_SESSION['user'] ?? null;

    $id = is_array($user)
        ? filter_var($user['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : false;

    if (!is_array($user) || $id === false) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo json_encode(['error' => 'Authentication required'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    $role = $user['role'] ?? null;
    if ($allowedRoles !== [] && (empty($allowedRoles) || !in_array($role, $allowedRoles, true))) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo json_encode(['error' => 'Access denied'], JSON_UNESCAPED_SLASHES);
        exit;
    }

    return $user;
}