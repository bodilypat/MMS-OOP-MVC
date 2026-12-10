<!-- 
  OOP-MVC Medical Management System
  Backend/api/appointments/create.php
  This file handles the API Endpoint request to create a new appointment.
-->
  
<?php

// Creates a new appointment.
// Accepts JSON or application/x-www-form-urlencoded request bodies.

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST, OPTIONS');
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

function respond(int $status, array $payload): void
{
    http_response_code($status);
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function scalarString(array $input, string $field): ?string
{
    if (!array_key_exists($field, $input) || !is_scalar($input[$field])) {
        return null;
    }

    $value = trim((string) $input[$field]);
    return $value === '' ? null : $value;
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (stripos($contentType, 'application/json') !== false) {
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        respond(400, ['success' => false, 'error' => 'Invalid JSON body']);
    }

    try {
        $input = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        respond(400, ['success' => false, 'error' => 'Invalid JSON body']);
    }

    if (!is_array($input)) {
        respond(400, ['success' => false, 'error' => 'JSON body must be an object']);
    }
} elseif (stripos($contentType, 'application/x-www-form-urlencoded') !== false
    || stripos($contentType, 'multipart/form-data') !== false) {
    $input = $_POST;
} else {
    respond(415, ['success' => false, 'error' => 'Unsupported Content-Type']);
}

$fields = [];
foreach (['patient_name', 'email', 'phone', 'appointment_date', 'appointment_time'] as $field) {
    $value = scalarString($input, $field);
    if ($value === null) {
        respond(422, ['success' => false, 'error' => "Missing required field: {$field}"]);
    }
    $fields[$field] = $value;
}

$patientName = $fields['patient_name'];
$email = $fields['email'];
$phone = $fields['phone'];
$date = $fields['appointment_date'];
$time = $fields['appointment_time'];
$reasonValue = scalarString($input, 'reason');
$reason = $reasonValue ?? '';

if (strlen($patientName) > 100) {
    respond(422, ['success' => false, 'error' => 'patient_name is too long']);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 191) {
    respond(422, ['success' => false, 'error' => 'Invalid email address']);
}

if (strlen($phone) > 30) {
    respond(422, ['success' => false, 'error' => 'phone is too long']);
}

if (strlen($reason) > 1000) {
    respond(422, ['success' => false, 'error' => 'reason is too long']);
}

$dateTime = DateTimeImmutable::createFromFormat('!Y-m-d H:i', "{$date} {$time}");
$validDateTime = $dateTime
    && $dateTime->format('Y-m-d') === $date
    && $dateTime->format('H:i') === $time;

if (!$validDateTime) {
    respond(422, ['success' => false, 'error' => 'Invalid appointment_date or appointment_time']);
}

if ($dateTime < new DateTimeImmutable()) {
    respond(422, ['success' => false, 'error' => 'Appointment cannot be in the past']);
}

require_once __DIR__ . '/../../config/database.php';

/** @var PDO $pdo */
if (!isset($pdo) || !($pdo instanceof PDO)) {
    respond(500, ['success' => false, 'error' => 'Database connection unavailable']);
}

try {
    $stmt = $pdo->prepare(
        'INSERT INTO appointments
            (patient_name, email, phone, appointment_date, appointment_time, reason)
         VALUES
            (:patient_name, :email, :phone, :appointment_date, :appointment_time, :reason)'
    );

    $stmt->execute([
        'patient_name' => $patientName,
        'email' => $email,
        'phone' => $phone,
        'appointment_date' => $date,
        'appointment_time' => $time,
        'reason' => $reason,
    ]);

    respond(201, [
        'success' => true,
        'message' => 'Appointment created successfully',
        'data' => ['id' => (int) $pdo->lastInsertId()],
    ]);
} catch (PDOException $exception) {
    respond(500, ['success' => false, 'error' => 'Failed to create appointment']);
}
