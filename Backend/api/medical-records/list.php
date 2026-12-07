<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    respond(405, ['error' => 'Method not allowed']);
}

session_start();
$userId = $_SESSION['user_id'] ?? null;
if (!is_int($userId) && !(is_string($userId) && ctype_digit($userId))) {
    respond(401, ['error' => 'Authentication required']);
}
$userId = (int) $userId;

$limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT, [
    'options' => ['default' => 25, 'min_range' => 1, 'max_range' => 100],
]);
$offset = filter_input(INPUT_GET, 'offset', FILTER_VALIDATE_INT, [
    'options' => ['default' => 0, 'min_range' => 0],
]);
if ($limit === false || $offset === false) {
    respond(400, ['error' => 'Invalid pagination parameters']);
}

try {
    $dsn = getenv('DB_DSN');
    $dbUser = getenv('DB_USER');
    $dbPassword = getenv('DB_PASSWORD');
    if (!$dsn || $dbUser === false || $dbPassword === false) {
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