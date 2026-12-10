<!-- 
  OOP-MVC Medical Management System
  Backend/api/medical-records/get.php
  Handles API requests to retrieve a specific medical record or a list of medical records for the authenticated user.
-->
  
<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

function respondMedicalRecords(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode(
        $body,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    respondMedicalRecords(405, ['error' => 'Method not allowed']);
}

session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
    'cookie_secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
]);

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
if ($userId === false) {
    respondMedicalRecords(401, ['error' => 'Authentication required']);
}

$host = getenv('DB_HOST');
$database = getenv('DB_NAME');
$username = getenv('DB_USER');
$password = getenv('DB_PASSWORD');
if (!$host || !$database || $username === false || $username === '' ||
    $password === false) {
    respondMedicalRecords(500, ['error' => 'Service configuration error']);
}

$limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT);
$offset = filter_input(INPUT_GET, 'offset', FILTER_VALIDATE_INT);
$limit = $limit === null ? 20 : $limit;
$offset = $offset === null ? 0 : $offset;

$id = null;
if (array_key_exists('id', $_GET)) {
    $id = filter_var($_GET['id'], FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
}

if ($limit === false || $limit < 1 || $limit > 100 ||
    $offset === false || $offset < 0 ||
    ($id !== null && $id === false)) {
    respondMedicalRecords(400, ['error' => 'Invalid query parameters']);
}

try {
    $pdo = new PDO(
        "mysql:host={$host};dbname={$database};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

    if ($id !== null) {
        $query = $pdo->prepare(
            'SELECT id, patient_id, record_date, record_type, provider, summary, created_at
             FROM medical_records
             WHERE id = :id AND user_id = :user_id
             LIMIT 1'
        );
        $query->execute(['id' => $id, 'user_id' => $userId]);
        $record = $query->fetch();

        if (!$record) {
            respondMedicalRecords(404, ['error' => 'Medical record not found']);
        }

        respondMedicalRecords(200, ['data' => $record]);
    }

    $countQuery = $pdo->prepare('SELECT COUNT(*) FROM medical_records WHERE user_id = :user_id');
    $countQuery->execute(['user_id' => $userId]);
    $total = (int) $countQuery->fetchColumn();

    $query = $pdo->prepare(
        'SELECT id, patient_id, record_date, record_type, provider, summary, created_at
         FROM medical_records
         WHERE user_id = :user_id
         ORDER BY record_date DESC, id DESC
         LIMIT :limit OFFSET :offset'
    );
    $query->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $query->bindValue(':limit', $limit, PDO::PARAM_INT);
    $query->bindValue(':offset', $offset, PDO::PARAM_INT);
    $query->execute();

    respondMedicalRecords(200, [
        'data' => $query->fetchAll(),
        'pagination' => [
            'limit' => $limit,
            'offset' => $offset,
            'total' => $total,
        ],
    ]);
} catch (Throwable $exception) {
    error_log('Medical records API error: ' . $exception->getMessage());
    respondMedicalRecords(500, ['error' => 'Internal server error']);
}
