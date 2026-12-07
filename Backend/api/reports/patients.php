<?php
declare(strict_types=1);

/**
 * Patients report endpoint (GET).
 * Configure DB_HOST, DB_PORT, DB_NAME, DB_USER and DB_PASSWORD in the environment.
 * Expects a `patients` table with id, first_name, last_name, date_of_birth,
 * gender, and created_at columns, and a session role of admin/doctor/clinician.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

function respond(int $status, array $payload): never
{
	http_response_code($status);
	echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
	header('Allow: GET');
	respond(405, ['error' => 'Method not allowed']);
}

session_start();
$role = strtolower((string) ($_SESSION['role'] ?? ''));
if (empty($_SESSION['user_id']) || !in_array($role, ['admin', 'doctor', 'clinician'], true)) {
	respond(403, ['error' => 'Access denied']);
}

try {
	$host = getenv('DB_HOST') ?: '127.0.0.1';
	$port = getenv('DB_PORT') ?: '3306';
	$database = getenv('DB_NAME');
	$username = getenv('DB_USER');
	$password = getenv('DB_PASSWORD');
	if (!$database || $username === false || $password === false) {
		throw new RuntimeException('Database configuration is incomplete');
	}

	$pdo = new PDO(
		"mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
		$username,
		$password,
		[PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
	);

	$conditions = [];
	$params = [];
	foreach (['from' => '>=', 'to' => '<'] as $key => $operator) {
		if (!isset($_GET[$key]) || $_GET[$key] === '') {
			continue;
		}
		$input = (string) $_GET[$key];
		$date = DateTimeImmutable::createFromFormat('!Y-m-d', $input);
		if (!$date || $date->format('Y-m-d') !== $input) {
			respond(400, ['error' => "Invalid {$key} date; use YYYY-MM-DD"]);
		}
		$placeholder = $key === 'from' ? ':date_from' : ':date_to';
		$params[$placeholder] = $key === 'to'
			? $date->modify('+1 day')->format('Y-m-d')
			: $date->format('Y-m-d');
		$conditions[] = "created_at {$operator} {$placeholder}";
	}

	if (isset($_GET['gender']) && trim((string) $_GET['gender']) !== '') {
		$conditions[] = 'gender = :gender';
		$params[':gender'] = trim((string) $_GET['gender']);
	}
	if (isset($_GET['search']) && trim((string) $_GET['search']) !== '') {
		$conditions[] = '(first_name LIKE :first_name OR last_name LIKE :last_name)';
		$term = '%' . trim((string) $_GET['search']) . '%';
		$params[':first_name'] = $term;
		$params[':last_name'] = $term;
	}

	$where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
	$page = max(1, filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT) ?: 1);
	$requestedLimit = filter_var($_GET['limit'] ?? 25, FILTER_VALIDATE_INT);
	$limit = max(1, min(100, $requestedLimit === false ? 25 : $requestedLimit));
	$offset = ($page - 1) * $limit;

	$count = $pdo->prepare("SELECT COUNT(*) FROM patients{$where}");
	$count->execute($params);
	$total = (int) $count->fetchColumn();

	$report = $pdo->prepare(
		"SELECT id, first_name, last_name, date_of_birth, gender, created_at
		 FROM patients{$where} ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset"
	);
	foreach ($params as $placeholder => $value) {
		$report->bindValue($placeholder, $value, PDO::PARAM_STR);
	}
	$report->bindValue(':limit', $limit, PDO::PARAM_INT);
	$report->bindValue(':offset', $offset, PDO::PARAM_INT);
	$report->execute();

	respond(200, [
		'data' => $report->fetchAll(PDO::FETCH_ASSOC),
		'summary' => ['total' => $total],
		'pagination' => [
			'page' => $page,
			'limit' => $limit,
			'pages' => (int) ceil($total / $limit),
		],
	]);
} catch (Throwable $exception) {
	error_log('Patients report failed: ' . $exception->getMessage());
	respond(500, ['error' => 'Unable to generate patient report']);
}
