<?php

/**
 * OOP-MVC Medical Management System
 * Backend/api/appointments/list.php
 * Handles the API endpoint used to list appointments.
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

function sendJsonResponse(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    sendJsonResponse(204, []);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    sendJsonResponse(405, ['success' => false, 'error' => 'Method not allowed']);
}

require_once __DIR__ . '/../../config/database.php';

try {
    if (!function_exists('getDatabaseConnection')) {
        throw new RuntimeException('Database connection function is unavailable');
    }

    $pdo = getDatabaseConnection();

    $page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
    $limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT);

    $page = is_int($page) && $page > 0 ? $page : 1;
    $limit = is_int($limit) && $limit > 0 ? min($limit, 100) : 20;
    $offset = ($page - 1) * $limit;

    $where = [];
    $params = [];

    if (isset($_GET['status']) && trim((string) $_GET['status']) !== '') {
        $where[] = 'status = :status';
        $params['status'] = trim((string) $_GET['status']);
    }

    if (isset($_GET['date']) && trim((string) $_GET['date']) !== '') {
        $date = trim((string) $_GET['date']);
        $dateObj = DateTime::createFromFormat('!Y-m-d', $date);

        if (!$dateObj || $dateObj->format('Y-m-d') !== $date) {
            sendJsonResponse(400, [
                'success' => false,
                'error' => 'Invalid date format. Use Y-m-d',
            ]);
        }

        $where[] = 'appointment_date = :date';
        $params['date'] = $date;
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM appointments {$whereSql}");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $sql = "SELECT * FROM appointments {$whereSql} "
        . 'ORDER BY appointment_date DESC, appointment_time DESC LIMIT :limit OFFSET :offset';
    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {
        $stmt->bindValue(':' . $key, $value, PDO::PARAM_STR);
    }

    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    sendJsonResponse(200, [
        'success' => true,
        'data' => $stmt->fetchAll(PDO::FETCH_ASSOC),
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'pages' => $limit > 0 ? (int) ceil($total / $limit) : 0,
        ],
    ]);
} catch (Throwable $e) {
    sendJsonResponse(500, [
        'success' => false,
        'error' => 'Failed to retrieve appointments',
    ]);
}
