<?php
declare(strict_types=1);

require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/validation.php';
require_once __DIR__ . '/../../controllers/PatientController.php';

try {
    if (!function_exists('requireMethod')) {
        throw new RuntimeException('Required HTTP method helper is unavailable.');
    }
    requireMethod('GET');

    if (!function_exists('requirePositiveId')) {
        throw new RuntimeException('Required patient ID validation helper is unavailable.');
    }

    $id = requirePositiveId($_GET['id'] ?? null);

    if (!class_exists('PatientController', false)) {
        throw new RuntimeException('Patient controller is unavailable.');
    }

    (new PatientController())->show($id);
} catch (InvalidArgumentException $e) {
    error_log('[patients.get] ' . $e->getMessage());

    if (function_exists('apiError')) {
        apiError(400, 'INVALID_REQUEST', $e->getMessage());
    } else {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'error' => [
                'code' => 'INVALID_REQUEST',
                'message' => $e->getMessage(),
            ],
        ], JSON_UNESCAPED_SLASHES);
    }
} catch (Throwable $e) {
    error_log('[patients.get] ' . $e->getMessage());

    if (function_exists('apiError')) {
        apiError(500, 'INTERNAL_ERROR', 'Unable to retrieve the patient.');
    } else {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'error' => [
                'code' => 'INTERNAL_ERROR',
                'message' => 'Unable to retrieve the patient.',
            ],
        ], JSON_UNESCAPED_SLASHES);
    }
}