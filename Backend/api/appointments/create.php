<?php

// Create a new appointment.
// Expects a JSON or application/x-www-form-urlencoded request body.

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
    echo json_encode($payload);
    exit;
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (stripos($contentType, 'application/json') !== false) {
    $raw = file_get_contents('php://input');
    $input = json_decode($raw ?: '{}', true);
    if (!is_array($input)) {
        respond(400, ['success' => false, 'error' => 'Invalid JSON body']);
    }
} else {
    $input = $_POST;
}

$required = ['patient_name', 'email', 'phone', 'appointment_date', 'appointment_time'];
foreach ($required as $field) {
    if (!isset($input[$field]) || trim((string) $input[$field]) === '') {
        respond(422, ['success' => false, 'error' => "Missing required field: {$field}"]);
    }
}

$patientName = trim((string) $input['patient_name']);
$email = trim((string) $input['email']);
$phone = trim((string) $input['phone']);
$date = trim((string) $input['appointment_date']);
$time = trim((string) $input['appointment_time']);
$reason = trim((string) ($input['reason'] ?? ''));

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(422, ['success' => false, 'error' => 'Invalid email address']);
}

$dateTime = DateTime::createFromFormat('Y-m-d H:i', "{$date} {$time}");
$validDateTime = $dateTime
    && $dateTime->format('Y-m-d') === $date
    && $dateTime->format('H:i') === $time;

if (!$validDateTime) {
    respond(422, ['success' => false, 'error' => 'Invalid appointment_date or appointment_time']);
}

if ($dateTime < new DateTime()) {
    respond(422, ['success' => false, 'error' => 'Appointment cannot be in the past']);
}

require_once __DIR__ . '/../../config/database.php';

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
