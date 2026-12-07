<?php
declare(strict_types=1);

// GET /api/reports/laboratory.php
// Configure DB_DSN, DB_USER and DB_PASSWORD in the server environment.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

function jsonResponse(int $code, array $payload): never
{
	http_response_code($code);
	echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
	header('Allow: GET');
	jsonResponse(405, ['error' => 'Method not allowed']);
}

session_start();
$role = $_SESSION['role'] ?? null;
if (empty($_SESSION['user_id']) || !is_string($role)) {
	jsonResponse(401, ['error' => 'Authentication required']);
}

$patientId = null;
if ($role === 'patient') {
	$patientId = filter_var($_SESSION['patient_id'] ?? null, FILTER_VALIDATE_INT);
	if (!$patientId || isset($_GET['patient_id'])) {
		jsonResponse(403, ['error' => 'Patients may only access their own reports']);
	}
} elseif (!in_array($role, ['admin', 'clinician', 'laboratory'], true)) {
	jsonResponse(403, ['error' => 'Insufficient permissions']);
} elseif (isset($_GET['patient_id'])) {
	$patientId = filter_var($_GET['patient_id'], FILTER_VALIDATE_INT);
	if (!$patientId || $patientId < 1) {
		jsonResponse(400, ['error' => 'Invalid patient_id']);
	}
}

$isDate = static function ($value): bool {
	if (!is_string($value)) return false;
	$date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
	return $date !== false && $date->format('Y-m-d') === $value;
};
$start = $_GET['start_date'] ?? null;
$end = $_GET['end_date'] ?? null;
if (($start !== null && !$isDate($start)) || ($end !== null && !$isDate($end))) {
	jsonResponse(400, ['error' => 'Dates must use YYYY-MM-DD format']);
}
if ($start !== null && $end !== null && $start > $end) {
	jsonResponse(400, ['error' => 'start_date must be on or before end_date']);
}

$statuses = ['pending', 'processing', 'completed', 'cancelled'];
$status = $_GET['status'] ?? null;
if ($status !== null && (!is_string($status) || !in_array($status, $statuses, true))) {
	jsonResponse(400, ['error' => 'Invalid status']);
}
$search = $_GET['q'] ?? null;
if ($search !== null && (!is_string($search) || strlen($search) > 100)) {
	jsonResponse(400, ['error' => 'Search query must be 100 characters or fewer']);
}
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$limit = filter_var($_GET['limit'] ?? 25, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
if ($page === false || $limit === false) {
	jsonResponse(400, ['error' => 'page must be positive and limit must be between 1 and 100']);
}

try {
	$dsn = getenv('DB_DSN');
	if (!$dsn) throw new RuntimeException('DB_DSN is not configured');
	$pdo = new PDO($dsn, getenv('DB_USER') ?: '', getenv('DB_PASSWORD') ?: '', [
		PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
		PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
		PDO::ATTR_EMULATE_PREPARES => false,
	]);

	$conditions = [];
	$params = [];
	if ($patientId !== null) {
		$conditions[] = 'patient_id = :patient_id';
		$params['patient_id'] = $patientId;
	}
	if ($start !== null) {
		$conditions[] = 'COALESCE(resulted_at, ordered_at) >= :start_date';
		$params['start_date'] = $start . ' 00:00:00';
	}
	if ($end !== null) {
		$conditions[] = 'COALESCE(resulted_at, ordered_at) < :end_date';
		$params['end_date'] = (new DateTimeImmutable($end))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
	}
	if ($status !== null) {
		$conditions[] = 'status = :status';
		$params['status'] = $status;
	}
	if ($search !== null && $search !== '') {
		$conditions[] = 'test_name LIKE :search';
		$params['search'] = '%' . $search . '%';
	}
	$where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';

	$count = $pdo->prepare('SELECT COUNT(*) FROM laboratory_results' . $where);
	$count->execute($params);
	$total = (int) $count->fetchColumn();

	$summaryQuery = $pdo->prepare('SELECT status, COUNT(*) AS result_count FROM laboratory_results' . $where . ' GROUP BY status');
	$summaryQuery->execute($params);
	$summary = array_fill_keys($statuses, 0);
	foreach ($summaryQuery->fetchAll() as $row) {
		if (array_key_exists($row['status'], $summary)) $summary[$row['status']] = (int) $row['result_count'];
	}

	$query = $pdo->prepare(
		'SELECT id, patient_id, test_name, result_value, unit, reference_range, status, ordered_at, resulted_at
		 FROM laboratory_results' . $where . '
		 ORDER BY COALESCE(resulted_at, ordered_at) DESC, id DESC LIMIT :limit OFFSET :offset'
	);
	foreach ($params as $key => $value) $query->bindValue(':' . $key, $value);
	$query->bindValue(':limit', $limit, PDO::PARAM_INT);
	$query->bindValue(':offset', ($page - 1) * $limit, PDO::PARAM_INT);
	$query->execute();

	jsonResponse(200, [
		'data' => $query->fetchAll(),
		'summary' => $summary,
		'pagination' => [
			'page' => $page,
			'limit' => $limit,
			'total' => $total,
			'total_pages' => (int) ceil($total / $limit),
		],
	]);
} catch (Throwable $exception) {
	error_log('Laboratory reports API: ' . $exception->getMessage());
	jsonResponse(500, ['error' => 'Unable to retrieve laboratory reports']);
}
