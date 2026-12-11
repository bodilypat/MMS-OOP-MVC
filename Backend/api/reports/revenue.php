<?php
/**
 * Revenue report endpoint (GET).
 * Requires an authenticated session with an admin or manager role.
 * Supports from/to (YYYY-MM-DD), doctor_id, patient_id, page, and limit filters.
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    respond(405, ['error' => 'Method not allowed']);
}

session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
]);

if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
    respond(500, ['error' => 'Unable to start session']);
}

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
if ($userId === false || $userId <= 0) {
    respond(401, ['error' => 'Authentication required']);
}

$role = strtolower(trim((string) ($_SESSION['role'] ?? '')));
if (!in_array($role, ['admin', 'manager'], true)) {
    respond(403, ['error' => 'You do not have permission to view this report']);
}

