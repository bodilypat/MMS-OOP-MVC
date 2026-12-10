<!-- 
  delete.php
  This file handles the API request to delete (deactivate) a specific patient by ID.
-->
  
<?php
declare(strict_types=1);

require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/validation.php';
require_once __DIR__ . '/../../controllers/PatientController.php';

requireMethod('DELETE');

try {
    $validationFunction = 'requirePositiveId';
    if (!function_exists($validationFunction)) {
        throw new RuntimeException('Patient ID validation helper is unavailable.');
    }

    $id = $validationFunction($_GET['id'] ?? null);
} catch (InvalidArgumentException $e) {
    apiError(400, 'INVALID_PATIENT_ID', 'A valid patient ID is required.');
} catch (Throwable $e) {
    error_log('[patients.delete] ' . $e->getMessage());
    apiError(500, 'INTERNAL_ERROR', 'Unable to deactivate the patient.');
}

try {
    $controllerClass = 'PatientController';
    if (!class_exists($controllerClass)) {
        foreach (get_declared_classes() as $declaredClass) {
            if (substr($declaredClass, strrpos($declaredClass, '\\') + 1) === $controllerClass) {
                $controllerClass = $declaredClass;
                break;
            }
        }
    }

    if (!class_exists($controllerClass)) {
        throw new RuntimeException('PatientController is unavailable.');
    }

    $controller = new $controllerClass();
    $controller->destroy($id);
} catch (Throwable $e) {
    error_log('[patients.delete] ' . $e->getMessage());

    apiError(500, 'INTERNAL_ERROR', 'Unable to deactivate the patient.');
}