<?php
declare(strict_types=1);

/**
 * Get Billing Summary API Endpoint
 * GET /Backend/api/billing/summary.php
 * Requires an authenticated session with an admin, billing, or patient role.
 */

header('Content-Type: application/json; charset=utf-8');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function billingSummaryRespond(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    billingSummaryRespond(405, ['success' => false, 'error' => 'Method not allowed']);
}

$user = $_SESSION['user'] ?? null;
if (!is_array($user) && isset($_SESSION['user_id'])) {
    $user = ['id' => $_SESSION['user_id'], 'role' => $_SESSION['role'] ?? null];
}

if (!$user) {
    billingSummaryRespond(401, ['success' => false, 'error' => 'Authentication required']);
}

$role = strtolower((string) ($user['role'] ?? $_SESSION['role'] ?? ''));
if (!in_array($role, ['admin', 'billing', 'patient'], true)) {
    billingSummaryRespond(403, ['success' => false, 'error' => 'Insufficient permissions']);
}

try {
    if (!isset($pdo) || !($pdo instanceof PDO)) {
        $dsn = getenv('DB_DSN') ?: '';
        $userName = getenv('DB_USER') ?: '';
        $password = getenv('DB_PASS') ?: '';

        if ($dsn === '') {
            throw new RuntimeException('Database configuration is unavailable');
        }

        $pdo = new PDO($dsn, $userName, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }

    $where = '';
    $parameters = [];

    if ($role === 'patient') {
        $patientId = (int) ($user['id'] ?? $_SESSION['user_id'] ?? 0);
        if ($patientId <= 0) {
            billingSummaryRespond(403, ['success' => false, 'error' => 'Invalid patient session']);
        }

        $where = ' WHERE patient_id = :patient_id';
        $parameters['patient_id'] = $patientId;
    }

    $sql = "
        SELECT
            COUNT(*) AS invoice_count,
            COALESCE(SUM(total_amount), 0) AS total_amount,
            COALESCE(SUM(CASE WHEN LOWER(status) = 'paid' THEN total_amount ELSE 0 END), 0) AS paid_amount,
            COALESCE(SUM(CASE WHEN LOWER(status) <> 'paid' THEN total_amount ELSE 0 END), 0) AS outstanding_amount,
            COALESCE(SUM(CASE WHEN LOWER(status) NOT IN ('paid', 'cancelled')
                AND due_date < CURDATE() THEN total_amount ELSE 0 END), 0) AS overdue_amount,
            SUM(CASE WHEN LOWER(status) NOT IN ('paid', 'cancelled')
                AND due_date < CURDATE() THEN 1 ELSE 0 END) AS overdue_count
        FROM billing_invoices
        $where
    ";

    $statement = $pdo->prepare($sql);
    $statement->execute($parameters);
    $summary = $statement->fetch() ?: [];

    $today = (new DateTimeImmutable('today'))->format('Y-m-d');

    billingSummaryRespond(200, [
        'success' => true,
        'summary' => [
            'invoice_count' => (int) ($summary['invoice_count'] ?? 0),
            'total_amount' => (float) ($summary['total_amount'] ?? 0),
            'paid_amount' => (float) ($summary['paid_amount'] ?? 0),
            'outstanding_amount' => (float) ($summary['outstanding_amount'] ?? 0),
            'overdue_amount' => (float) ($summary['overdue_amount'] ?? 0),
            'overdue_count' => (int) ($summary['overdue_count'] ?? 0),
            'as_of' => $today,
        ],
    ]);
} catch (Throwable $exception) {
    billingSummaryRespond(500, [
        'success' => false,
        'error' => 'Unable to generate billing summary',
    ]);
}

