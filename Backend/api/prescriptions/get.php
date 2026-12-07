<?php
declare(strict_types=1);

/**
 * GET /api/prescriptions/get.php
 * Returns prescriptions belonging to the authenticated user.
 * Configure DB_DSN, DB_USER, and DB_PASSWORD in the server environment.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    respond(405, ['error' => 'Method not allowed']);
}

session_start();
$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
if (!$userId || $userId < 1) {
    respond(401, ['error' => 'Authentication required']);
}

$limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT);
$offset = filter_input(INPUT_GET, 'offset', FILTER_VALIDATE_INT);
$limit = $limit === false || $limit === null ? 50 : max(1, min($limit, 100));
$offset = $offset === false || $offset === null ? 0 : max(0, $offset);

try {
    $dsn = getenv('DB_DSN');
    if (!$dsn) {
        throw new RuntimeException('Database configuration is missing');
    }

    $pdo = new PDO($dsn, getenv('DB_USER') ?: '', getenv('DB_PASSWORD') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $query = <<<'SQL'
        SELECT id, medication_name, dosage, frequency, start_date, end_date, instructions, created_at
        FROM prescriptions
        WHERE user_id = :user_id
        ORDER BY created_at DESC, id DESC
        LIMIT :limit OFFSET :offset
        SQL;
    $statement = $pdo->prepare($query);
    $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
    $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
    $statement->execute();

    respond(200, ['data' => $statement->fetchAll(), 'limit' => $limit, 'offset' => $offset]);
} catch (Throwable $exception) {
    error_log('Unable to fetch prescriptions: ' . $exception->getMessage());
    respond(500, ['error' => 'Unable to retrieve prescriptions']);
}