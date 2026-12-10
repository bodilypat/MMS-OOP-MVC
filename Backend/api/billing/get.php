<!-- 
  OOP-MVC Medical Management System
  Get Billing Invoice API Endpoint
  GET /Backend/api/billing/get.php
  Requires an authenticated session with a user role of admin, billing, or patient.
-->

<?php
declare(strict_types=1);

/**
 * GET /api/billing/get.php
 * Requires an application bootstrap that sets the authenticated user session
 * and provides a PDO instance in $pdo (or a DB_DSN/DB_USER/DB_PASS env config).
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

function respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode(
        $payload,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    respond(405, ['error' => 'Method not allowed']);
}

// Set SESSION_SECURE_COOKIE=1 in production when serving over HTTPS.
session_set_cookie_params([
    'httponly' => true,
    'secure' => filter_var(getenv('SESSION_SECURE_COOKIE') ?: '0', FILTER_VALIDATE_BOOLEAN),
    'samesite' => 'Lax',
]);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$userId = filter_var(
    $_SESSION['user_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
$role = is_string($_SESSION['role'] ?? null) ? strtolower($_SESSION['role']) : '';

if ($userId === false || $userId === null) {
    respond(401, ['error' => 'Authentication required']);
}

try {
    // Replace this block with the application's shared, centrally configured PDO bootstrap if available.
    if (!isset($pdo) || !$pdo instanceof PDO) {
        $dsn = getenv('DB_DSN');
        if (!$dsn) {
            throw new RuntimeException('Database configuration is unavailable');
        }

        $pdo = new PDO($dsn, getenv('DB_USER') ?: '', getenv('DB_PASS') ?: '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    $isBillingStaff = in_array($role, ['admin', 'billing'], true);
    $where = [];
    $params = [];

    if (!$isBillingStaff) {
        // Patients can only access billing records linked to their own account.
        $where[] = 'patient_id = :session_user_id';
        $params[':session_user_id'] = $userId;
    } elseif (isset($_GET['patient_id'])) {
        $patientId = filter_var(
            $_GET['patient_id'],
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($patientId === false) {
            respond(400, ['error' => 'Invalid patient_id']);
        }
        $where[] = 'patient_id = :patient_id';
        $params[':patient_id'] = $patientId;
    }

    if (isset($_GET['invoice_id'])) {
        $invoiceId = filter_var(
            $_GET['invoice_id'],
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if ($invoiceId === false) {
            respond(400, ['error' => 'Invalid invoice_id']);
        }
        $where[] = 'id = :invoice_id';
        $params[':invoice_id'] = $invoiceId;
    }

    if (isset($_GET['status'])) {
        if (!is_string($_GET['status'])) {
            respond(400, ['error' => 'Invalid status']);
        }

        $status = strtolower(trim($_GET['status']));
        $allowedStatuses = ['draft', 'pending', 'paid', 'overdue', 'cancelled', 'refunded'];
        if (!in_array($status, $allowedStatuses, true)) {
            respond(400, ['error' => 'Invalid status']);
        }
        $where[] = 'status = :status';
        $params[':status'] = $status;
    }

    $limit = isset($_GET['limit']) ? filter_var($_GET['limit'], FILTER_VALIDATE_INT) : 25;
    $offset = isset($_GET['offset']) ? filter_var($_GET['offset'], FILTER_VALIDATE_INT) : 0;

    if ($limit === false || $limit === null || $limit < 1 || $limit > 100 ||
        $offset === false || $offset === null || $offset < 0) {
        respond(400, ['error' => 'Invalid pagination parameters']);
    }

    $sql = 'SELECT id, patient_id, invoice_number, amount, currency, status, issued_at, due_at, paid_at '
        . 'FROM billing_invoices';

    if ($where !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= ' ORDER BY issued_at DESC LIMIT :limit OFFSET :offset';

    $statement = $pdo->prepare($sql);
    foreach ($params as $key => $value) {
        $statement->bindValue(
            $key,
            $value,
            is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR
        );
    }
    $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
    $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
    $statement->execute();

    respond(200, [
        'data' => $statement->fetchAll(),
        'pagination' => [
            'limit' => $limit,
            'offset' => $offset,
        ],
    ]);
} catch (Throwable $exception) {
    // Log details server-side only; never expose database errors or patient data.
    error_log('Billing API error: ' . $exception->getMessage());
    respond(500, ['error' => 'Unable to retrieve billing records']);
}
