<?php
/**
 * OOP-MVC Medical Management System
 * Backend/api/prescriptions/list.php
 * Handles API requests to list prescriptions for the authenticated user.
 */
declare(strict_types=1);

<?php
declare(strict_types=1);

/** GET /api/prescriptions/list.php */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function jsonResponse(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    jsonResponse(405, ['error' => 'Method not allowed']);
}

session_start();
$patientId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
if (!$patientId || $patientId < 1) {
    jsonResponse(401, ['error' => 'Authentication required']);
}

$limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT);
$offset = filter_input(INPUT_GET, 'offset', FILTER_VALIDATE_INT);
$limit = $limit === false || $limit === null ? 25 : max(1, min($limit, 100));
$offset = $offset === false || $offset === null ? 0 : max(0, $offset);

$dsn = getenv('DB_DSN');
if (!$dsn) {
    error_log('Prescription API: DB_DSN is not configured');
    jsonResponse(500, ['error' => 'Internal server error']);
}

try {
    $pdo = new PDO($dsn, getenv('DB_USER') ?: '', getenv('DB_PASSWORD') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $query = $pdo->prepare(
        'SELECT id, medication_name, dosage, frequency, start_date, end_date, status, created_at
         FROM prescriptions
         WHERE patient_id = :patient_id
         ORDER BY created_at DESC, id DESC
         LIMIT :row_limit OFFSET :row_offset'
    );
    $query->bindValue(':patient_id', $patientId, PDO::PARAM_INT);
    $query->bindValue(':row_limit', $limit, PDO::PARAM_INT);
    $query->bindValue(':row_offset', $offset, PDO::PARAM_INT);
    $query->execute();

    jsonResponse(200, [
        'data' => $query->fetchAll(),
        'pagination' => ['limit' => $limit, 'offset' => $offset],
    ]);
} catch (Throwable $exception) {
    error_log('Prescription API query failed: ' . $exception->getMessage());
    jsonResponse(500, ['error' => 'Internal server error']);
}