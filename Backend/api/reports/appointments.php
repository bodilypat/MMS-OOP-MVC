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

if (empty($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['admin', 'manager'], true)) {
    respond(401, ['error' => 'Authentication required']);
}

$dateIsValid = static function (string $date): bool {
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $parsed !== false && $parsed->format('Y-m-d') === $date;
};

$from = trim((string) ($_GET['from'] ?? ''));
$to = trim((string) ($_GET['to'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));
$doctorId = filter_var($_GET['doctor_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$patientId = filter_var($_GET['patient_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$limit = filter_var($_GET['limit'] ?? 50, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);

if (($from !== '' && !$dateIsValid($from)) || ($to !== '' && !$dateIsValid($to))) {
    respond(400, ['error' => 'Dates must be in YYYY-MM-DD format']);
}
if ($from !== '' && $to !== '' && $from > $to) {
    respond(400, ['error' => 'The from date must not be after the to date']);
}
if ($status !== '' && !in_array($status, ['scheduled', 'confirmed', 'completed', 'cancelled', 'no_show'], true)) {
    respond(400, ['error' => 'Invalid appointment status']);
}
if ($doctorId === false || $patientId === false || $page === false || $limit === false) {
    respond(400, ['error' => 'Invalid numeric filter or pagination value']);
}

try {
    $pdo = new PDO((string) getenv('DB_DSN'), (string) getenv('DB_USER'), (string) getenv('DB_PASSWORD'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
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
            'pages' => (int) ceil($total / $limit),
        ],
    ]);
} catch (Throwable $exception) {
    error_log('Appointments report failed: ' . $exception->getMessage());
    respond(500, ['error' => 'Unable to retrieve appointments report']);
}