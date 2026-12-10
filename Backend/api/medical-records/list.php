<?php
declare(strict_types=1);

/**
 * OOP-MVC Medical Management System
 * Backend/api/medical-records/list.php
 * Handles API requests to list medical records for the authenticated user.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function paginationValue(string $name, int $default, int $minimum, ?int $maximum = null): int
{
    if (!array_key_exists($name, $_GET)) {
        return $default;
    }

    $value = $_GET[$name];
    if (!is_string($value) && !is_int($value)) {
        respond(400, ['error' => 'Invalid pagination parameters']);
    }

    $filtered = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => $minimum],
    ]);
    if ($filtered === false || ($maximum !== null && $filtered > $maximum)) {
        respond(400, ['error' => 'Invalid pagination parameters']);
    }

    return $filtered;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    respond(405, ['error' => 'Method not allowed']);
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'samesite' => 'Lax',
    ]);
    session_start();
}

$userId = $_SESSION['user_id'] ?? null;
if (!is_int($userId) && !(is_string($userId) && ctype_digit($userId))) {
    respond(401, ['error' => 'Authentication required']);
}
$userId = (int) $userId;
if ($userId < 1) {
    respond(401, ['error' => 'Authentication required']);
}

$limit = paginationValue('limit', 25, 1, 100);
$offset = paginationValue('offset', 0, 0);

try {
    $dsn = getenv('DB_DSN');
    $dbUser = getenv('DB_USER');
    $dbPassword = getenv('DB_PASSWORD');
    if ($dsn === false || $dsn === '' || $dbUser === false || $dbPassword === false) {
        throw new RuntimeException('Database configuration is missing');
    }

    $pdo = new PDO($dsn, $dbUser, $dbPassword, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $statement = $pdo->prepare(
        'SELECT id, title, record_type, record_date, created_at
         FROM medical_records
         WHERE user_id = :user_id
         ORDER BY record_date DESC, id DESC
         LIMIT :limit OFFSET :offset'
    );
    $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
    $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
    $statement->execute();

    respond(200, [
        'data' => $statement->fetchAll(),
        'limit' => $limit,
        'offset' => $offset,
    ]);
} catch (Throwable $exception) {
    error_log('Medical records list endpoint failed: ' . $exception->getMessage());
    respond(500, ['error' => 'Unable to retrieve medical records']);
}