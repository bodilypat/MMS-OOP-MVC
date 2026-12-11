<?php
declare(strict_types=1);

/**
 * GET /api/reports/appointments.php
 * Configure DB_DSN, DB_USER, and DB_PASSWORD in the server environment.
 * Requires appointments, patients, and doctors tables with the selected columns.
 */
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    respond(405, ['error' => 'Method not allowed']);
}

if (empty($_SESSION['user_id'])) {
    respond(401, ['error' => 'Authentication required']);
}
if (!in_array($_SESSION['role'] ?? '', ['admin', 'manager'], true)) {
    respond(403, ['error' => 'You do not have permission to view this report']);
}

$dateIsValid = static function (string $date): bool {
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $parsed !== false && $parsed->format('Y-m-d') === $date;
};

$optionalPositiveInt = static function (string $name): ?int {
    if (!array_key_exists($name, $_GET) || trim((string) $_GET[$name]) === '') {
        return null;
    }

    $value = filter_var($_GET[$name], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($value === false) {
        respond(400, ['error' => 'Invalid numeric filter or pagination value']);
    }

    return $value;
};

$from = trim((string) ($_GET['from'] ?? ''));
$to = trim((string) ($_GET['to'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));
$doctorId = $optionalPositiveInt('doctor_id');
$patientId = $optionalPositiveInt('patient_id');
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$limit = filter_var($_GET['limit'] ?? 50, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);

if (!is_string($_GET['from'] ?? '') || !is_string($_GET['to'] ?? '') || !is_string($_GET['status'] ?? '')) {
    respond(400, ['error' => 'Invalid filter value']);
}
if (($from !== '' && !$dateIsValid($from)) || ($to !== '' && !$dateIsValid($to))) {
    respond(400, ['error' => 'Dates must be in YYYY-MM-DD format']);
}
if ($from !== '' && $to !== '' && $from > $to) {
    respond(400, ['error' => 'The from date must not be after the to date']);
}
if ($status !== '' && !in_array($status, ['scheduled', 'confirmed', 'completed', 'cancelled', 'no_show'], true)) {
    respond(400, ['error' => 'Invalid appointment status']);
}
if ($page === false || $limit === false) {
    respond(400, ['error' => 'Invalid numeric filter or pagination value']);
}

try {
    $dsn = getenv('DB_DSN');
    if ($dsn === false || trim($dsn) === '') {
        throw new RuntimeException('DB_DSN is not configured');
    }

    $pdo = new PDO($dsn, (string) getenv('DB_USER'), (string) getenv('DB_PASSWORD'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $conditions = [];
    $params = [];
    if ($from !== '') {
        $conditions[] = 'a.appointment_date >= :from_date';
        $params['from_date'] = $from . ' 00:00:00';
    }
    if ($to !== '') {
        $conditions[] = 'a.appointment_date < :to_date';
        $params['to_date'] = (new DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
    }
    if ($status !== '') {
        $conditions[] = 'a.status = :status';
        $params['status'] = $status;
    }
    if ($doctorId !== null) {
        $conditions[] = 'a.doctor_id = :doctor_id';
        $params['doctor_id'] = $doctorId;
    }
    if ($patientId !== null) {
        $conditions[] = 'a.patient_id = :patient_id';
        $params['patient_id'] = $patientId;
    }

    $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
    $count = $pdo->prepare('SELECT COUNT(*) FROM appointments a' . $where);
    $count->execute($params);
    $total = (int) $count->fetchColumn();

    $offset = ($page - 1) * $limit;
    $sql = 'SELECT a.id, a.appointment_date, a.status, a.reason,
                   a.patient_id, CONCAT(p.first_name, \' \', p.last_name) AS patient_name,
                   a.doctor_id, CONCAT(d.first_name, \' \', d.last_name) AS doctor_name
            FROM appointments a
            INNER JOIN patients p ON p.id = a.patient_id
            INNER JOIN doctors d ON d.id = a.doctor_id' . $where .
           ' ORDER BY a.appointment_date DESC, a.id DESC LIMIT :limit OFFSET :offset';
    $query = $pdo->prepare($sql);
    foreach ($params as $key => $value) {
        $query->bindValue(':' . $key, $value);
    }
    $query->bindValue(':limit', $limit, PDO::PARAM_INT);
    $query->bindValue(':offset', $offset, PDO::PARAM_INT);
    $query->execute();

    respond(200, [
        'data' => $query->fetchAll(),
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'pages' => $limit > 0 ? (int) ceil($total / $limit) : 0,
        ],
    ]);
} catch (Throwable $exception) {
    error_log('Appointments report failed: ' . $exception->getMessage());
    respond(500, ['error' => 'Unable to retrieve appointments report']);
}