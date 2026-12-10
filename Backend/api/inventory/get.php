<?php
declare(strict_types=1);

/**
 * GET /Backend/api/inventory/get.php
 * Requires an authenticated PHP session and a PDO MySQL database configured
 * with DB_HOST, DB_NAME, DB_USER, and DB_PASSWORD environment variables.
 */
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function respond(int $status, array $body): void
{
	http_response_code($status);
	echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
}

function positiveInt(string $name, int $default, int $maximum = PHP_INT_MAX): ?int
{
	if (!array_key_exists($name, $_GET)) {
		return $default;
	}

	$value = trim((string)$_GET[$name]);
	if (!preg_match('/^[1-9][0-9]*$/', $value)) {
		return null;
	}

	$number = filter_var($value, FILTER_VALIDATE_INT, [
		'options' => ['min_range' => 1, 'max_range' => $maximum],
	]);

	return $number === false ? null : $number;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
	header('Allow: GET');
	respond(405, ['success' => false, 'error' => 'Method not allowed']);
}

if (empty($_SESSION['user_id'])) {
	respond(401, ['success' => false, 'error' => 'Authentication required']);
}

$id = null;
if (array_key_exists('id', $_GET)) {
	$id = positiveInt('id', 0);
	if ($id === null) {
		respond(400, ['success' => false, 'error' => 'Invalid inventory id']);
	}
}

$page = positiveInt('page', 1);
if ($page === null) {
	respond(400, ['success' => false, 'error' => 'Invalid page']);
}

$limit = positiveInt('limit', 25, 100);
if ($limit === null) {
	respond(400, ['success' => false, 'error' => 'Invalid limit']);
}
$offset = ($page - 1) * $limit;

$search = substr(trim((string)($_GET['search'] ?? '')), 0, 100);
$category = substr(trim((string)($_GET['category'] ?? '')), 0, 100);
$lowStock = isset($_GET['low_stock']) && $_GET['low_stock'] === '1';

try {
	$host = getenv('DB_HOST') ?: '127.0.0.1';
	$dbName = getenv('DB_NAME') ?: '';
	$dbUser = getenv('DB_USER') ?: '';
	$dbPassword = getenv('DB_PASSWORD') ?: '';

	if ($dbName === '' || $dbUser === '') {
		throw new RuntimeException('Database configuration is missing');
	}

	$pdo = new PDO(
		"mysql:host={$host};dbname={$dbName};charset=utf8mb4",
		$dbUser,
		$dbPassword,
		[
			PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
			PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
			PDO::ATTR_EMULATE_PREPARES => false,
		]
	);

	$conditions = [];
	$params = [];

	if ($id !== null) {
		$conditions[] = 'id = :id';
		$params[':id'] = $id;
	}
	if ($search !== '') {
		$conditions[] = '(name LIKE :search OR sku LIKE :search)';
		$params[':search'] = '%' . $search . '%';
	}
	if ($category !== '') {
		$conditions[] = 'category = :category';
		$params[':category'] = $category;
	}
	if ($lowStock) {
		$conditions[] = 'quantity <= reorder_level';
	}

	$where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';

	$count = $pdo->prepare('SELECT COUNT(*) FROM inventory' . $where);
	foreach ($params as $key => $value) {
		$count->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
	}
	$count->execute();
	$total = (int)$count->fetchColumn();

	if ($id !== null) {
		$stmt = $pdo->prepare(
			'SELECT id, name, sku, category, quantity, unit, reorder_level, expiry_date, updated_at '
			. 'FROM inventory' . $where . ' LIMIT 1'
		);
		foreach ($params as $key => $value) {
			$stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
		}
		$stmt->execute();
		$item = $stmt->fetch();

		if (!$item) {
			respond(404, ['success' => false, 'error' => 'Inventory item not found']);
		}
		respond(200, ['success' => true, 'data' => $item]);
	}

	$stmt = $pdo->prepare(
		'SELECT id, name, sku, category, quantity, unit, reorder_level, expiry_date, updated_at '
		. 'FROM inventory' . $where . ' ORDER BY name ASC LIMIT :limit OFFSET :offset'
	);
	foreach ($params as $key => $value) {
		$stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
	}
	$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
	$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
	$stmt->execute();

	$totalPages = $limit > 0 ? (int)ceil($total / $limit) : 0;
	respond(200, [
		'success' => true,
		'data' => $stmt->fetchAll(),
		'pagination' => [
			'page' => $page,
			'limit' => $limit,
			'total' => $total,
			'total_pages' => $totalPages,
		],
	]);
} catch (Throwable $e) {
	error_log('Inventory API error: ' . $e->getMessage());
	respond(500, ['success' => false, 'error' => 'Unable to retrieve inventory']);
}
