<!-- 
  OOP-MVC Medical Management System
  Backend/api/prescriptions/create.php
  Handles API requests to create a new prescription for the authenticated user.
-->

<?php

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

require_once __DIR__ . '/../../config/database.php';

/** @var PDO $pdo Database connection provided by the database configuration. */

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$required = ['patient_id', 'doctor_id', 'medications'];
foreach ($required as $field) {
    if (!array_key_exists($field, $input) || $input[$field] === '' || $input[$field] === null) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => "Missing required field: {$field}"]);
        exit;
    }
}

if (!is_numeric($input['patient_id']) || !is_numeric($input['doctor_id'])) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid patient or doctor ID']);
    exit;
}

if (!is_array($input['medications']) || count($input['medications']) === 0) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'medications must be a non-empty array']);
    exit;
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        'INSERT INTO prescriptions (patient_id, doctor_id, diagnosis, notes, status, created_at)
         VALUES (:patient_id, :doctor_id, :diagnosis, :notes, :status, NOW())'
    );
    $stmt->execute([
        'patient_id' => (int) $input['patient_id'],
        'doctor_id' => (int) $input['doctor_id'],
        'diagnosis' => $input['diagnosis'] ?? null,
        'notes' => $input['notes'] ?? null,
        'status' => $input['status'] ?? 'active',
    ]);

    $prescriptionId = (int) $pdo->lastInsertId();

    $medicationStmt = $pdo->prepare(
        'INSERT INTO prescription_medications
         (prescription_id, medication_name, dosage, frequency, duration, instructions)
         VALUES (:prescription_id, :medication_name, :dosage, :frequency, :duration, :instructions)'
    );

    foreach ($input['medications'] as $index => $medication) {
        if (!is_array($medication) || empty($medication['medication_name'])) {
            throw new InvalidArgumentException("Medication at index {$index} requires medication_name");
        }

        $medicationStmt->execute([
            'prescription_id' => $prescriptionId,
            'medication_name' => $medication['medication_name'],
            'dosage' => $medication['dosage'] ?? null,
            'frequency' => $medication['frequency'] ?? null,
            'duration' => $medication['duration'] ?? null,
            'instructions' => $medication['instructions'] ?? null,
        ]);
    }

    $pdo->commit();

    http_response_code(201);
    echo json_encode([
        'success' => true,
        'message' => 'Prescription created successfully',
        'data' => ['id' => $prescriptionId],
    ]);
} catch (InvalidArgumentException $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => $exception->getMessage()]);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to create prescription']);
}
