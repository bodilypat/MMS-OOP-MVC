<?php
declare(strict_types=1);

/**
 * GET /api/reports/pharmacy.php?from=YYYY-MM-DD&to=YYYY-MM-DD
 *
 * Expects a PDO connection configured with DB_DSN, DB_USER and DB_PASS, and an
 * authenticated session containing $_SESSION['user']['role'].
 * Tables: pharmacy_dispensing(id, medicine_id, quantity, unit_price, dispensed_at)
 *         medicines(id, name, stock_quantity, reorder_level)
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $payload): never
{
	http_response_code($status);
	echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
	header('Allow: GET');
	respond(405, ['error' => 'Method not allowed']);
}

session_start();
$role = $_SESSION['user']['role'] ?? null;
if (!in_array($role, ['admin', 'pharmacist'], true)) {
	respond(isset($_SESSION['user']) ? 403 : 401, ['error' => 'Authentication required']);
}

$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');
$datePattern = '/^\d{4}-\d{2}-\d{2}$/D';
$fromDate = DateTimeImmutable::createFromFormat('!Y-m-d', $from);
$toDate = DateTimeImmutable::createFromFormat('!Y-m-d', $to);
if (!is_string($from) || !is_string($to)
	|| !preg_match($datePattern, $from) || !preg_match($datePattern, $to)
	|| !$fromDate || $fromDate->format('Y-m-d') !== $from
	|| !$toDate || $toDate->format('Y-m-d') !== $to
	|| $from > $to
	|| $fromDate->diff($toDate)->days > 366) {
	respond(422, ['error' => 'Provide a valid date range of no more than 367 days']);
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

	// Half-open date range includes all times on the requested end date.
	$rangeParams = [':start' => $from . ' 00:00:00', ':end' => $toDate->modify('+1 day')->format('Y-m-d') . ' 00:00:00'];

	$summaryQuery = $pdo->prepare(
		'SELECT COUNT(*) AS dispense_count,
				COALESCE(SUM(quantity), 0) AS units_dispensed,
				COALESCE(SUM(quantity * unit_price), 0) AS dispensed_value
		 FROM pharmacy_dispensing
		 WHERE dispensed_at >= :start AND dispensed_at < :end'
	);
	$summaryQuery->execute($rangeParams);
	$summary = $summaryQuery->fetch();

	$topQuery = $pdo->prepare(
		'SELECT m.id AS medicine_id, m.name AS medicine,
				SUM(d.quantity) AS units_dispensed,
				SUM(d.quantity * d.unit_price) AS dispensed_value
		 FROM pharmacy_dispensing d
		 INNER JOIN medicines m ON m.id = d.medicine_id
		 WHERE d.dispensed_at >= :start AND d.dispensed_at < :end
		 GROUP BY m.id, m.name
		 ORDER BY units_dispensed DESC, m.name ASC
		 LIMIT 10'
	);
	$topQuery->execute($rangeParams);

	$dailyQuery = $pdo->prepare(
		'SELECT DATE(dispensed_at) AS report_date,
				COUNT(*) AS dispense_count,
				COALESCE(SUM(quantity), 0) AS units_dispensed,
				COALESCE(SUM(quantity * unit_price), 0) AS dispensed_value
		 FROM pharmacy_dispensing
		 WHERE dispensed_at >= :start AND dispensed_at < :end
		 GROUP BY DATE(dispensed_at)
		 ORDER BY report_date ASC'
	);
	$dailyQuery->execute($rangeParams);

	$stockQuery = $pdo->query(
		'SELECT id AS medicine_id, name AS medicine,
				stock_quantity, reorder_level
		 FROM medicines
		 WHERE stock_quantity <= reorder_level
		 ORDER BY stock_quantity ASC, name ASC'
	);

	respond(200, [
		'period' => ['from' => $from, 'to' => $to],
		'summary' => [
			'dispense_count' => (int) $summary['dispense_count'],
			'units_dispensed' => (int) $summary['units_dispensed'],
			'dispensed_value' => (float) $summary['dispensed_value'],
		],
		'top_medicines' => array_map(static function (array $row): array {
			return [
				'medicine_id' => (int) $row['medicine_id'],
				'medicine' => $row['medicine'],
				'units_dispensed' => (int) $row['units_dispensed'],
				'dispensed_value' => (float) $row['dispensed_value'],
			];
		}, $topQuery->fetchAll()),
		'daily' => $dailyQuery->fetchAll(),
		'low_stock' => $stockQuery->fetchAll(),
	]);
} catch (Throwable $e) {
	error_log('Pharmacy report failed: ' . $e->getMessage());
	respond(500, ['error' => 'Unable to generate pharmacy report']);
}
