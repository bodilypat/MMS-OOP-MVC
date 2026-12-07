<?php
declare(strict_types=1);

/**
 * GET /api/reports/dashboard.php?from=YYYY-MM-DD&to=YYYY-MM-DD
 *
 * Requires a PDO MySQL connection configured with DB_DSN, DB_USER and DB_PASS.
 * Expected tables: patients(created_at), appointments(appointment_date, status),
 * and medical_records(created_at). This endpoint returns aggregate data only.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    respond(405, ['error' => 'Method not allowed']);
}

// The application must establish this session during sign-in.
ini_set('session.use_strict_mode', '1');
session_start();
if (empty($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['admin', 'doctor'], true)) {
    respond(401, ['error' => 'Authentication required']);
}

$utc = new DateTimeZone('UTC');
$today = new DateTimeImmutable('today', $utc);
$defaultFrom = $today->sub(new DateInterval('P29D'))->format('Y-m-d');
$from = $_GET['from'] ?? $defaultFrom;
$to = $_GET['to'] ?? $today->format('Y-m-d');

$parseDate = static function ($value) use ($utc): ?DateTimeImmutable {
    if (!is_string($value)) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $utc);
    return $date && $date->format('Y-m-d') === $value ? $date : null;
};

$fromDate = $parseDate($from);
$toDate = $parseDate($to);
if (!$fromDate || !$toDate || $fromDate > $toDate || $fromDate->diff($toDate)->days > 364) {
    respond(400, ['error' => 'Provide valid from/to dates spanning no more than 365 days']);
}

try {
    $dsn = getenv('DB_DSN');
    if (!$dsn) {
        throw new RuntimeException('Database configuration is missing');
    }
    $pdo = new PDO($dsn, getenv('DB_USER') ?: '', getenv('DB_PASS') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $start = $fromDate->format('Y-m-d 00:00:00');
    $endExclusive = $toDate->modify('+1 day')->format('Y-m-d 00:00:00');

    $patientStmt = $pdo->prepare(
        'SELECT COUNT(*) AS total,
                COALESCE(SUM(created_at >= :start AND created_at < :end), 0) AS new_in_period
         FROM patients'
    );
    $patientStmt->execute(['start' => $start, 'end' => $endExclusive]);
    $patients = $patientStmt->fetch();

    $appointmentStmt = $pdo->prepare(
        'SELECT COUNT(*) AS total,
                COALESCE(SUM(LOWER(status) = \'completed\'), 0) AS completed,
                COALESCE(SUM(LOWER(status) = \'cancelled\'), 0) AS cancelled,
                COALESCE(SUM(LOWER(status) = \'scheduled\'), 0) AS scheduled
         FROM appointments
         WHERE appointment_date >= :start AND appointment_date < :end'
    );
    $appointmentStmt->execute(['start' => $start, 'end' => $endExclusive]);
    $appointments = $appointmentStmt->fetch();

    $recordsStmt = $pdo->prepare(
        'SELECT COUNT(*) AS total
         FROM medical_records
         WHERE created_at >= :start AND created_at < :end'
    );
    $recordsStmt->execute(['start' => $start, 'end' => $endExclusive]);
    $records = $recordsStmt->fetch();

    respond(200, [
        'period' => ['from' => $fromDate->format('Y-m-d'), 'to' => $toDate->format('Y-m-d')],
        'patients' => [
            'total' => (int) $patients['total'],
            'new_in_period' => (int) $patients['new_in_period'],
        ],
        'appointments' => [
            'total' => (int) $appointments['total'],
            'completed' => (int) $appointments['completed'],
            'cancelled' => (int) $appointments['cancelled'],
            'scheduled' => (int) $appointments['scheduled'],
        ],
        'medical_records_created' => (int) $records['total'],
    ]);
} catch (Throwable $exception) {
    // Keep database details and patient data out of API error responses.
    error_log('Dashboard report failed: ' . $exception->getMessage());
    respond(500, ['error' => 'Unable to load dashboard report']);
}