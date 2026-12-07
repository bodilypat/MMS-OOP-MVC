<?php
declare(strict_types=1);

/**
 * GET /api/reports/inventory.php
 * Query parameters: q, category, low_stock=1, expiring_within=30,
 * page=1, per_page=50. Requires an authenticated inventory-capable session.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $data): never
{
	http_response_code($status);
	echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
	header('Allow: GET');
	respond(405, ['error' => 'Method not allowed']);
}

if (session_status() !== PHP_SESSION_ACTIVE) {
	session_start();
}
$role = $_SESSION['user']['role'] ?? $_SESSION['role'] ?? null;
if (empty($_SESSION['user_id']) && empty($_SESSION['user']['id'])) {
	respond(401, ['error' => 'Authentication required']);
}
if (!in_array($role, ['admin', 'pharmacist', 'inventory_manager'], true)) {
	respond(403, ['error' => 'Insufficient permissions']);
}

$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['default' => 1, 'min_range' => 1]]);
$perPage = filter_input(INPUT_GET, 'per_page', FILTER_VALIDATE_INT, ['options' => ['default' => 50, 'min_range' => 1, 'max_range' => 200]]);
$expiringWithin = filter_input(INPUT_GET, 'expiring_within', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 3650]]);
$page = $page ?: 1;
$perPage = $perPage ?: 50;
$offset = ($page - 1) * $perPage;
$lowStockOnly = ($_GET['low_stock'] ?? '') === '1';
$q = trim((string)($_GET['q'] ?? ''));
$category = trim((string)($_GET['category'] ?? ''));

try {
	$dsn = getenv('DB_DSN');
	if (!$dsn) {
		throw new RuntimeException('Database configuration is missing');
	}
	$pdo = new PDO($dsn, getenv('DB_USER') ?: '', getenv('DB_PASSWORD') ?: '', [
		PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
		PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
		PDO::ATTR_EMULATE_PREPARES => false,
	]);

	// Expected columns: id, name, category, quantity, unit, reorder_level,
	// expiry_date, batch_number. Adapt this query to the application's schema.
	$where = [];
	$params = [];
	if ($q !== '') {
		$where[] = '(name LIKE :q OR batch_number LIKE :q)';
		$params[':q'] = '%' . $q . '%';
	}
	if ($category !== '') {
		$where[] = 'category = :category';
		$params[':category'] = $category;
	}
	if ($lowStockOnly) {
		$where[] = 'quantity <= reorder_level';
	}
	if ($expiringWithin !== null && $expiringWithin !== false) {
		$where[] = 'expiry_date IS NOT NULL AND expiry_date <= DATE_ADD(CURRENT_DATE, INTERVAL :days DAY) AND expiry_date >= CURRENT_DATE';
		$params[':days'] = $expiringWithin;
	}
	$filterSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

	$count = $pdo->prepare('SELECT COUNT(*) FROM inventory' . $filterSql);
	$count->execute($params);
	$total = (int)$count->fetchColumn();

	$statement = $pdo->prepare(
		'SELECT id, name, category, quantity, unit, reorder_level, expiry_date, batch_number,
				CASE WHEN quantity <= reorder_level THEN 1 ELSE 0 END AS is_low_stock
		 FROM inventory' . $filterSql .
		' ORDER BY name ASC LIMIT :limit OFFSET :offset'
	);
	foreach ($params as $key => $value) {
		$statement->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
	}
	$statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
	$statement->bindValue(':offset', $offset, PDO::PARAM_INT);
	$statement->execute();
	$items = $statement->fetchAll();

	$summary = $pdo->query(
		'SELECT COUNT(*) AS item_count,
				COALESCE(SUM(quantity), 0) AS total_quantity,
				COALESCE(SUM(CASE WHEN quantity <= reorder_level THEN 1 ELSE 0 END), 0) AS low_stock_count,
				COALESCE(SUM(CASE WHEN expiry_date < CURRENT_DATE THEN 1 ELSE 0 END), 0) AS expired_count
		 FROM inventory'
	)->fetch();

	respond(200, [
		'data' => $items,
		'summary' => $summary,
		'pagination' => [
			'page' => $page,
			'per_page' => $perPage,
			'total' => $total,
			'total_pages' => (int)ceil($total / $perPage),
		],
	]);
} catch (Throwable $e) {
	error_log('Inventory report API error: ' . $e->getMessage());
	respond(500, ['error' => 'Unable to generate inventory report']);
}
