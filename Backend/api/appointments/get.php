<!-- 
  OOP-MVC Medical Management System
  Backend/api/appointments/get.php
  This file handles the API Endpoint request to retrieve one appointment or a filtered list of appointments.
-->
  
<?php

/**
 * Retrieve one appointment or a filtered list of appointments.
 */

header('Content-Type: application/json; charset=UTF-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET, OPTIONS');
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

try {
    $dsn = sprintf(
        'mysql:host=%s;dbname=%s;charset=utf8mb4',
        getenv('DB_HOST') ?: '127.0.0.1',
        getenv('DB_NAME') ?: 'appointments'
    );

    $pdo = new PDO(
        $dsn,
        getenv('DB_USER') ?: 'root',
        getenv('DB_PASSWORD') ?: '',
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    if (isset($_GET['id']) && $_GET['id'] !== '') {
        $id = filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($id === false) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Invalid appointment ID']);
            exit;
        }

        $stmt = $pdo->prepare('SELECT * FROM appointments WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $appointment = $stmt->fetch();

        if (!$appointment) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Appointment not found']);
            exit;
        }

        echo json_encode(['success' => true, 'data' => $appointment], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $sql = 'SELECT * FROM appointments';
    $params = [];

    if (isset($_GET['status']) && trim((string) $_GET['status']) !== '') {
        $sql .= ' WHERE status = :status';
        $params['status'] = trim((string) $_GET['status']);
    }

    $sql .= ' ORDER BY appointment_date DESC, appointment_time DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $appointments = $stmt->fetchAll();

    echo json_encode([
        'success' => true,
        'data' => $appointments,
        'count' => count($appointments),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $exception) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Unable to retrieve appointments',
    ], JSON_UNESCAPED_UNICODE);
}
