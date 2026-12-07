<?php
declare(strict_types=1);

/**
 * Billing list endpoint (GET).
 * Configure BILLING_DB_DSN, BILLING_DB_USER, and BILLING_DB_PASSWORD.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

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

if (session_status() !== PHP_SESSION_ACTIVE) {
	session_start();
}
if (empty($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['admin', 'billing'], true)) {
	respond(403, ['error' => 'Forbidden']);
}

$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$perPage = filter_input(INPUT_GET, 'per_page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]) ?: 25;
$status = $_GET['status'] ?? null;
$statuses = ['pending', 'paid', 'overdue', 'cancelled'];
if ($status !== null && (!is_string($status) || !in_array($status, $statuses, true))) {
	respond(400, ['error' => 'Invalid status']);
}

$dsn = getenv('BILLING_DB_DSN');
if (!$dsn) {
	respond(500, ['error' => 'Service configuration error']);
}

try {
	$pdo = new PDO($dsn, getenv('BILLING_DB_USER') ?: null, getenv('BILLING_DB_PASSWORD') ?: null, [
		PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
		PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
		PDO::ATTR_EMULATE_PREPARES => false,
	]);

	$filter = $status === null ? '' : ' WHERE status = :status';
	$count = $pdo->prepare('SELECT COUNT(*) FROM billing' . $filter);
	if ($status !== null) {
		$count->bindValue(':status', $status, PDO::PARAM_STR);
	}
	$count->execute();
	$total = (int) $count->fetchColumn();

	$query = $pdo->prepare(
		'SELECT id, invoice_number, patient_id, amount, currency, status, due_date, created_at '
		. 'FROM billing' . $filter . ' ORDER BY created_at DESC LIMIT :limit OFFSET :offset'
	);
	if ($status !== null) {
		$query->bindValue(':status', $status, PDO::PARAM_STR);
	}
	$query->bindValue(':limit', $perPage, PDO::PARAM_INT);
	$query->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
	$query->execute();

	respond(200, [
		'data' => $query->fetchAll(),
		'pagination' => [
			'page' => $page,
			'per_page' => $perPage,
			'total' => $total,
			'pages' => (int) ceil($total / $perPage),
		],
	]);
} catch (Throwable $exception) {
	error_log('Billing list endpoint failed: ' . $exception->getMessage());
	respond(500, ['error' => 'Unable to retrieve billing records']);
}
