<?php

declare(strict_types=1);

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../middleware/auth.php';

require_once __DIR__ . '/../../controllers/PatientController.php';

require_once __DIR__ . '/../../models/Patient.php';

require_once __DIR__ . '/../../helpers/validation.php';

require_once __DIR__ . '/../../helpers/security.php';

require_once __DIR__ . '/../../middleware/role.php';

header('Content-Type: application/json; charset=utf-8');

if (!is_callable('requireMethod') || !is_callable('requireAuth') || !is_callable('requireRole')) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Required middleware helpers are unavailable.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

call_user_func('requireMethod', 'POST');

/** @var array<string, mixed> $user */
$user = call_user_func('requireAuth');
call_user_func('requireRole', $user, ['admin', 'doctor']);

/** @var \PDO $pdo */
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

$patientControllerClass = 'PatientController';
$controller = new $patientControllerClass($pdo);
$controller->create();