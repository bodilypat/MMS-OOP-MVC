<?php
declare(strict_types=1);

/** Billing reports endpoint. Requires an authenticated admin/accountant session. */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function jsonResponse(int $status, array $data): never
{
	http_response_code($status);
	echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
	header('Allow: GET');
	jsonResponse(405, ['error' => 'Method not allowed']);
}

session_start();
if (empty($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['admin', 'accountant'], true)) {
	jsonResponse(401, ['error' => 'Authentication required']);
}

$validDate = static function ($value): bool {
	if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
		return false;
	}
	$date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
	return $date !== false && $date->format('Y-m-d') === $value;
};

$from = $_GET['from'] ?? null;
$to = $_GET['to'] ?? null;
if (($from !== null && !$validDate($from)) || ($to !== null && !$validDate($to))) {
	jsonResponse(400, ['error' => 'Dates must use YYYY-MM-DD format']);
}
if ($from !== null && $to !== null && $from > $to) {
	jsonResponse(400, ['error' => 'The from date must not be after the to date']);
}

try {
	$dsn = getenv('DB_DSN');
	if (!$dsn) {
		throw new RuntimeException('DB_DSN is not configured');
	}
	$db = new PDO($dsn, getenv('DB_USER') ?: '', getenv('DB_PASSWORD') ?: '', [
		PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
		PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
		PDO::ATTR_EMULATE_PREPARES => false,
	]);

	$conditions = [];
	$params = [];
	if ($from !== null) {
		$conditions[] = 'invoice_date >= :from_date';
		$params['from_date'] = $from;
	}
	if ($to !== null) {
		$conditions[] = 'invoice_date < DATE_ADD(:to_date, INTERVAL 1 DAY)';
		$params['to_date'] = $to;
	}
	$where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';

	$query = $db->prepare(
		'SELECT COUNT(*) AS invoice_count,
				COALESCE(SUM(total_amount), 0) AS billed_total,
				COALESCE(SUM(paid_amount), 0) AS paid_total,
				COALESCE(SUM(GREATEST(total_amount - paid_amount, 0)), 0) AS outstanding_total
		 FROM invoices' . $where
	);
	$query->execute($params);
	$summary = $query->fetch();

	$query = $db->prepare(
		'SELECT status, COUNT(*) AS invoice_count,
				COALESCE(SUM(total_amount), 0) AS billed_total,
				COALESCE(SUM(paid_amount), 0) AS paid_total
		 FROM invoices' . $where . ' GROUP BY status ORDER BY status'
	);
	$query->execute($params);
	$statuses = $query->fetchAll();

	jsonResponse(200, [
		'period' => ['from' => $from, 'to' => $to],
		'summary' => [
			'invoice_count' => (int) $summary['invoice_count'],
			'billed_total' => (float) $summary['billed_total'],
			'paid_total' => (float) $summary['paid_total'],
			'outstanding_total' => (float) $summary['outstanding_total'],
		],
		'by_status' => array_map(static fn(array $row): array => [
			'status' => (string) $row['status'],
			'invoice_count' => (int) $row['invoice_count'],
			'billed_total' => (float) $row['billed_total'],
			'paid_total' => (float) $row['paid_total'],
		], $statuses),
	]);
} catch (Throwable $e) {
	error_log('Billing report error: ' . $e->getMessage());
	jsonResponse(500, ['error' => 'Unable to generate billing report']);
}
