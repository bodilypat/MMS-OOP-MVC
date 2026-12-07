<?php
declare(strict_types=1);

// POST /api/medical-records/create.php
// Configure DB_DSN, DB_USER and DB_PASSWORD in the server environment.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function jsonResponse(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    jsonResponse(405, ['error' => 'Method not allowed']);
}

session_start();
$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
if (!$userId || !in_array($_SESSION['role'] ?? '', ['clinician', 'nurse', 'admin'], true)) {
    jsonResponse(401, ['error' => 'Authentication required']);
}

if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
    jsonResponse(415, ['error' => 'Content-Type must be application/json']);
}

$raw = file_get_contents('php://input');
if ($raw === false || strlen($raw) > 65536) {
    jsonResponse(413, ['error' => 'Request body is too large']);
}
$input = json_decode($raw, true);
if (!is_array($input) || json_last_error() !== JSON_ERROR_NONE) {
    jsonResponse(400, ['error' => 'Invalid JSON body']);
}

$patientId = filter_var($input['patient_id'] ?? null, FILTER_VALIDATE_INT);
$type = $input['record_type'] ?? null;
$title = $input['title'] ?? null;
$content = $input['content'] ?? null;
$allowedTypes = ['consultation', 'diagnosis', 'medication', 'lab_result', 'procedure', 'other'];

if (!$patientId || !is_string($type) || !in_array($type, $allowedTypes, true)) {
    jsonResponse(422, ['error' => 'Valid patient_id and record_type are required']);
}
if (!is_string($title) || trim($title) === '' || strlen($title) > 200) {
    jsonResponse(422, ['error' => 'title must be 1–200 characters']);
}
if (!is_string($content) || trim($content) === '' || strlen($content) > 50000) {
    jsonResponse(422, ['error' => 'content must be 1–50000 characters']);
}

$recordedAt = $input['recorded_at'] ?? gmdate('Y-m-d H:i:s');
if (!is_string($recordedAt)) {
    jsonResponse(422, ['error' => 'recorded_at must be a valid date/time']);
}
try {
    $recordedAt = (new DateTimeImmutable($recordedAt))
        ->setTimezone(new DateTimeZone('UTC'))
        ->format('Y-m-d H:i:s');
} catch (Throwable $e) {
    jsonResponse(422, ['error' => 'recorded_at must be a valid date/time']);
}

try {
    $pdo = new PDO(getenv('DB_DSN'), getenv('DB_USER') ?: null, getenv('DB_PASSWORD') ?: null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $patient = $pdo->prepare('SELECT id FROM patients WHERE id = :id');
    $patient->execute(['id' => $patientId]);
    if (!$patient->fetchColumn()) {
        jsonResponse(404, ['error' => 'Patient not found']);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO medical_records
            (patient_id, record_type, title, content, recorded_at, created_by, created_at)
         VALUES (:patient_id, :record_type, :title, :content, :recorded_at, :created_by, CURRENT_TIMESTAMP)'
    );
    $stmt->execute([
        'patient_id' => $patientId,
        'record_type' => $type,
        'title' => trim($title),
        'content' => trim($content),
        'recorded_at' => $recordedAt,
        'created_by' => $userId,
    ]);

    jsonResponse(201, ['data' => [
        'id' => (int) $pdo->lastInsertId(),
        'patient_id' => $patientId,
        'record_type' => $type,
        'title' => trim($title),
        'recorded_at' => $recordedAt,
    ]]);
} catch (Throwable $e) {
    error_log('Medical-record creation error: ' . $e->getMessage());
    jsonResponse(500, ['error' => 'Unable to create medical record']);
}