<!-- 
  update.php
  This file handles the API request to update an existing patient by ID.
-->

<?php
declare(strict_types=1);

// Load API dependencies relative to this endpoint so paths work on Windows
// and Unix systems.
require_once __DIR__ . '/../helpers/response.php';
require_once __DIR__ . '/../helpers/validation.php';
require_once __DIR__ . '/../controllers/PatientController.php';

requireMethod('PUT');

try {
    $rawId = $_GET['id'] ?? null;
    $id = (is_string($rawId) || is_int($rawId))
        ? filter_var(
            $rawId,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        )
        : false;

    if ($id === false) {
        apiError(400, 'INVALID_ID', 'A positive patient ID is required.');
    }

    $controller = new \\PatientController();
    $controller->update($id);
} catch (Throwable $e) {
    error_log('[patients.update] ' . $e->getMessage());

    apiError(500, 'INTERNAL_ERROR', 'Unable to update the patient.');
}