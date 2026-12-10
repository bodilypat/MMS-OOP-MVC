<!-- 
  OOP-MVC Medical Management System
  Backend/api/medical-records/create.php
  Handles API requests to create a new medical record for a patient.
-->
  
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

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    jsonResponse(405, ['error' => 'Method not allowed']);
}

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($userId === false || !in_array($_SESSION['role'] ?? '', ['clinician', 'nurse', 'admin'], true)) {
    jsonResponse(401, ['error' => 'Authentication required']);
}

$contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
if ($contentType !== 'application/json') {
    jsonResponse(415, ['error' => 'Content-Type must be application/json']);
}

$raw = file_get_contents('php://input');
if ($raw === false) {
    jsonResponse(400, ['error' => 'Unable to read request body']);
}
if (strlen($raw) > 65536) {
    jsonResponse(413, ['error' => 'Request body is too large']);
}
$input = json_decode($raw, true);
if (!is_array($input) || json_last_error() !== JSON_ERROR_NONE) {
    jsonResponse(400, ['error' => 'Invalid JSON body']);
}

$patientId = filter_var($input['patient_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$type = $input['record_type'] ?? null;
$title = is_string($input['title'] ?? null) ? trim($input['title']) : null;
$content = is_string($input['content'] ?? null) ? trim($input['content']) : null;
$allowedTypes = ['consultation', 'diagnosis', 'medication', 'lab_result', 'procedure', 'other'];

if ($patientId === false || !is_string($type) || !in_array($type, $allowedTypes, true)) {
    jsonResponse(422, ['error' => 'Valid patient_id and record_type are required']);
}
if ($title === null || $title === '' || mb_strlen($title, 'UTF-8') > 200) {
    jsonResponse(422, ['error' => 'title must be 1–200 characters']);
}
if ($content === null || $content === '' || mb_strlen($content, 'UTF-8') > 50000) {
    jsonResponse(422, ['error' => 'content must be 1–50000 characters']);
}

$recordedAt = $input['recorded_at'] ?? gmdate('Y-m-d H:i:s');
if (!is_string($recordedAt) || trim($recordedAt) === '') {
    jsonResponse(422, ['error' => 'recorded_at must be a valid date/time']);
}
try {
    $recordedAtValue = new DateTimeImmutable(trim($recordedAt));
    $errors = DateTimeImmutable::getLastErrors();
    if (is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
        throw new Exception('Invalid date/time');
    }
    $recordedAt = $recordedAtValue->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
} catch (Throwable $e) {
    jsonResponse(422, ['error' => 'recorded_at must be a valid date/time']);
}

try {
    $dsn = getenv('DB_DSN');
    if ($dsn === false || $dsn === '') {
        throw new RuntimeException('Database configuration is missing');
    }

    $pdo = new PDO($dsn, getenv('DB_USER') ?: null, getenv('DB_PASSWORD') ?: null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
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
        'title' => $title,
        'content' => $content,
        'recorded_at' => $recordedAt,
        'created_by' => $userId,
    ]);

    jsonResponse(201, ['data' => [
        'id' => (int) $pdo->lastInsertId(),
        'patient_id' => $patientId,
        'record_type' => $type,
        'title' => $title,
        'recorded_at' => $recordedAt,
    ]]);
} catch (Throwable $e) {
    error_log('Medical-record creation error: ' . $e->getMessage());
    jsonResponse(500, ['error' => 'Unable to create medical record']);
}