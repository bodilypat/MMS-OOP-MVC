<?php
/**
 * OOP-MVC Medical Management System
 * Invoices API Endpoint
 * GET /Backend/api/billing/invoices.php
 * Requires an authenticated session with an admin or billing role.
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    respond(405, ['success' => false, 'error' => 'Method not allowed']);
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$user = $_SESSION['user'] ?? null;
$role = $_SESSION['role'] ?? $_SESSION['user_role'] ?? ($user['role'] ?? null);

if (!$role) {
    respond(401, ['success' => false, 'error' => 'Authentication required']);
}

if (!in_array(strtolower((string) $role), ['admin', 'billing'], true)) {
    respond(403, ['success' => false, 'error' => 'Insufficient permissions']);
}

$databaseFile = dirname(__DIR__, 2) . '/config/database.php';
if (is_file($databaseFile)) {
    require_once $databaseFile;
}

try {
    if (isset($pdo) && $pdo instanceof PDO) {
        $db = $pdo;
    } elseif (class_exists('Database') && method_exists('Database', 'getConnection')) {
        $db = Database::getConnection();
    } else {
        respond(500, ['success' => false, 'error' => 'Database connection is unavailable']);
    }

    if (isset($_GET['id']) && $_GET['id'] !== '') {
        $id = filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            respond(400, ['success' => false, 'error' => 'Invalid invoice id']);
        }

        $stmt = $db->prepare('SELECT * FROM invoices WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $invoice = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$invoice) {
            respond(404, ['success' => false, 'error' => 'Invoice not found']);
        }

        respond(200, ['success' => true, 'data' => $invoice]);
    }

    $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
    $limit = filter_var($_GET['limit'] ?? 25, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]) ?: 25;
    $offset = ($page - 1) * $limit;

    $where = [];
    $params = [];

    if (isset($_GET['patient_id']) && $_GET['patient_id'] !== '') {
        $patientId = filter_var($_GET['patient_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($patientId === false) {
            respond(400, ['success' => false, 'error' => 'Invalid patient id']);
        }
        $where[] = 'patient_id = :patient_id';
        $params['patient_id'] = $patientId;
    }

    if (isset($_GET['status']) && trim((string) $_GET['status']) !== '') {
        $where[] = 'status = :status';
        $params['status'] = trim((string) $_GET['status']);
    }

    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $countStmt = $db->prepare("SELECT COUNT(*) FROM invoices $whereSql");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $stmt = $db->prepare("SELECT * FROM invoices $whereSql ORDER BY id DESC LIMIT :limit OFFSET :offset");
    foreach ($params as $key => $value) {
        $stmt->bindValue(':'.$key, $value);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    respond(200, [
        'success' => true,
        'data' => $stmt->fetchAll(PDO::FETCH_ASSOC),
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'pages' => (int) ceil($total / $limit),
        ],
    ]);
} catch (PDOException $exception) {
    respond(500, ['success' => false, 'error' => 'Unable to retrieve invoices']);
} catch (Throwable $exception) {
    respond(500, ['success' => false, 'error' => 'Unexpected server error']);
}



