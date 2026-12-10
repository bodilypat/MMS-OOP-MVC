<?php

/*
 * OOP-MVC Medical Management System
 * Backend/api/appointments/update.php
 * Handles API requests to update an existing appointment.
 */

header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: PUT, PATCH, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../../../config/database.php';

function respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($pdo)) {
    respond(500, ['success' => false, 'message' => 'Database connection unavailable']);
}

if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT', 'PATCH', 'POST'], true)) {
    respond(405, ['success' => false, 'message' => 'Method not allowed']);
}

$rawInput = file_get_contents('php://input');
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';

if (stripos($contentType, 'application/json') !== false) {
    $input = json_decode($rawInput, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        respond(400, ['success' => false, 'message' => 'Invalid JSON payload']);
    }
} else {
    $input = $_POST;
    if (!is_array($input) || !$input) {
        parse_str($rawInput, $input);
    }
}

if (!is_array($input)) {
    respond(400, ['success' => false, 'message' => 'Invalid request payload']);
}

$id = filter_var($input['id'] ?? $_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id < 1) {
    respond(400, ['success' => false, 'message' => 'Valid appointment id is required']);
}

$allowedFields = [
    'patient_id',
    'doctor_id',
    'appointment_date',
    'appointment_time',
    'status',
    'reason',
    'notes'
];

$updates = [];
$params = [];
foreach ($allowedFields as $field) {
    if (!array_key_exists($field, $input)) {
        continue;
    }

    $value = $input[$field];
    if (is_string($value)) {
        $value = trim($value);
    }

    if ($value === '') {
        $value = null;
    }

    if (in_array($field, ['patient_id', 'doctor_id'], true) && $value !== null) {
        $foreignId = filter_var($value, FILTER_VALIDATE_INT);
        if ($foreignId === false || $foreignId < 1) {
            respond(400, ['success' => false, 'message' => 'Valid ' . $field . ' is required']);
        }
        $value = $foreignId;
    }

    $updates[] = '`' . $field . '` = ?';
    $params[] = $value;
}

if (!$updates) {
    respond(400, ['success' => false, 'message' => 'No valid fields to update']);
}

try {
    $pdo->beginTransaction();

    $params[] = $id;
    $sql = 'UPDATE appointments SET ' . implode(', ', $updates) . ' WHERE id = ?';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    if ($stmt->rowCount() === 0) {
        $check = $pdo->prepare('SELECT id FROM appointments WHERE id = ? LIMIT 1');
        $check->execute([$id]);
        if (!$check->fetchColumn()) {
            $pdo->rollBack();
            respond(404, ['success' => false, 'message' => 'Appointment not found']);
        }
    }

    $pdo->commit();

    $select = $pdo->prepare('SELECT * FROM appointments WHERE id = ? LIMIT 1');
    $select->execute([$id]);
    $appointment = $select->fetch(PDO::FETCH_ASSOC);

    respond(200, [
        'success' => true,
        'message' => 'Appointment updated successfully',
        'data' => $appointment
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Appointment update failed: ' . $e->getMessage());
    respond(500, ['success' => false, 'message' => 'Failed to update appointment']);
}
