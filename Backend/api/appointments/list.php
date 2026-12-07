<?php

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

require_once __DIR__ . '/../../config/database.php';

try {
    if (!function_exists('getDatabaseConnection')) {
        throw new RuntimeException('Database connection function is unavailable');
    }

    $pdo = call_user_func('getDatabaseConnection');

    $page = max(1, filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?: 1);
    $limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT) ?: 20;
    $limit = min(max(1, $limit), 100);
    $offset = ($page - 1) * $limit;

    $where = [];
    $params = [];

    if (!empty($_GET['status'])) {
        $where[] = 'status = :status';
        $params['status'] = trim($_GET['status']);
    }

    if (!empty($_GET['date'])) {
        $date = trim($_GET['date']);
        $dateObj = DateTime::createFromFormat('Y-m-d', $date);
        if (!$dateObj || $dateObj->format('Y-m-d') !== $date) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid date format. Use Y-m-d']);
            exit;
        }
        $where[] = 'appointment_date = :date';
        $params['date'] = $date;
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM appointments $whereSql");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $sql = "SELECT * FROM appointments $whereSql ORDER BY appointment_date DESC, appointment_time DESC LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);

    foreach ($params as $key => $value) {
        $stmt->bindValue(':' . $key, $value);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    echo json_encode([
        'success' => true,
        'data' => $stmt->fetchAll(PDO::FETCH_ASSOC),
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'pages' => (int) ceil($total / $limit),
        ],
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Failed to retrieve appointments',
    ]);
}
