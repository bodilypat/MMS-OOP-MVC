<?php

header('Content-Type: application/json');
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
    echo json_encode($payload);
    exit;
}

if (!isset($pdo)) {
    respond(500, ['success' => false, 'message' => 'Database connection unavailable']);
}

if (!in_array($_SERVER['REQUEST_METHOD'], ['PUT', 'PATCH', 'POST'], true)) {
    respond(405, ['success' => false, 'message' => 'Method not allowed']);
}

$rawInput = file_get_contents('php://input');
$input = json_decode($rawInput, true);
if (!is_array($input)) {
    $input = $_POST;
}

$id = filter_var($input['id'] ?? $_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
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
    if (array_key_exists($field, $input)) {
        $value = $input[$field];
        if (is_string($value)) {
            $value = trim($value);
        }
        if ($value === '') {
            $value = null;
        }
        $updates[] = '`' . $field . '` = ?';
        $params[] = $value;
    }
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
        if (!$check->fetch()) {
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
