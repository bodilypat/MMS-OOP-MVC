<!-- 
  create.php
  This file handles the API request to create a new patient.
-->

<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../middleware/auth.php';
require_once __DIR__ . '/../../middleware/role.php';
require_once __DIR__ . '/../../controllers/PatientController.php';

header('Content-Type: application/json; charset=utf-8');

if (!is_callable('requireMethod') || !is_callable('requireAuth') || !is_callable('requireRole')) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Required middleware helpers are unavailable.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($pdo) || !$pdo instanceof \PDO) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database connection is unavailable.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!class_exists('PatientController')) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Patient controller is unavailable.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

requireMethod('POST');

/** @var array<string, mixed> $user */
$user = call_user_func('requireAuth');
call_user_func('requireRole', $user, ['admin', 'doctor']);

try {
    $controller = new PatientController($pdo);
    $controller->create();
} catch (Throwable $exception) {
    error_log('Patient registration failed: ' . $exception->getMessage());

    if (!headers_sent()) {
        http_response_code(500);
    }

    echo json_encode([
        'success' => false,
        'message' => 'Unable to register patient.',
    ], JSON_UNESCAPED_UNICODE);
}