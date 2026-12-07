<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

function jsonResponse(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'DELETE') {
    header('Allow: DELETE');
    jsonResponse(405, ['error' => 'Method not allowed']);
}

session_start();
$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
if (!$userId) {
    jsonResponse(401, ['error' => 'Authentication required']);
}

$body = json_decode(file_get_contents('php://input') ?: '', true);
$id = filter_var(
    (is_array($body) ? ($body['id'] ?? null) : null) ?? ($_GET['id'] ?? null),
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
if (!$id) {
    jsonResponse(400, ['error' => 'A valid prescription id is required']);
}

$host = getenv('DB_HOST');
$database = getenv('DB_NAME');
$username = getenv('DB_USER');
if ($host === false || $database === false || $username === false) {
    jsonResponse(500, ['error' => 'Database configuration is missing']);
}

try {
    $pdo = new PDO(
        "mysql:host={$host};dbname={$database};charset=utf8mb4",
        $username,
        getenv('DB_PASSWORD') ?: '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $statement = $pdo->prepare(
        'DELETE FROM prescriptions WHERE id = :id AND user_id = :user_id'
    );
    $statement->execute(['id' => $id, 'user_id' => $userId]);

    if ($statement->rowCount() === 0) {
        jsonResponse(404, ['error' => 'Prescription not found']);
    }
    jsonResponse(200, ['message' => 'Prescription deleted']);
} catch (PDOException $exception) {
    error_log('Prescription deletion failed: ' . $exception->getMessage());
    jsonResponse(500, ['error' => 'Unable to delete prescription']);
}