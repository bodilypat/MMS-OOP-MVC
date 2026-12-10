<?php
declare(strict_types=1);

/**
 * OOP-MVC Medical Management System
 * Backend/api/inventory/list.php
 * Lists inventory items with optional search and category filters.
 * Requires Authorization: Bearer <INVENTORY_API_TOKEN>.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $body): never
{
	http_response_code($status);
	echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
	header('Allow: GET');
	respond(405, ['error' => 'Method not allowed']);
}

// Set INVENTORY_API_TOKEN and database credentials in the server environment.
$expectedToken = getenv('INVENTORY_API_TOKEN');
$authorization = $_SERVER['HTTP_AUTHORIZATION']
	?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
	?? '';

if (!$expectedToken
	|| !preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)
	|| !hash_equals($expectedToken, trim($matches[1]))) {
	respond(401, ['error' => 'Unauthorized']);
}

$pageValue = filter_var($_GET['page'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$perPageValue = filter_var($_GET['per_page'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$page = $pageValue === false ? 1 : (int) $pageValue;
$perPage = $perPageValue === false ? 25 : min((int) $perPageValue, 100);
$offset = ($page - 1) * $perPage;
$search = trim((string) ($_GET['search'] ?? ''));
$category = trim((string) ($_GET['category'] ?? ''));

try {
	$host = getenv('DB_HOST') ?: '127.0.0.1';
	$database = getenv('DB_NAME') ?: '';
	$username = getenv('DB_USER') ?: '';
	$password = getenv('DB_PASSWORD') ?: '';

	if ($database === '' || $username === '') {
		throw new RuntimeException('Database configuration is missing');
	}

	$pdo = new PDO(
		"mysql:host={$host};dbname={$database};charset=utf8mb4",
		$username,
		$password,
		[
			PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
			PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
			PDO::ATTR_EMULATE_PREPARES => false,
		]
	);

	$conditions = [];
	$parameters = [];
	if ($search !== '') {
		$escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
		$conditions[] = '(name LIKE :search_name ESCAPE "\\\\" OR sku LIKE :search_sku ESCAPE "\\\\" OR batch_number LIKE :search_batch ESCAPE "\\\\")';
		$parameters['search_name'] = '%' . $escapedSearch . '%';
		$parameters['search_sku'] = '%' . $escapedSearch . '%';
		$parameters['search_batch'] = '%' . $escapedSearch . '%';
	}
	if ($category !== '') {
		$conditions[] = 'category = :category';
		$parameters['category'] = $category;
	}
	$where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';

	$count = $pdo->prepare("SELECT COUNT(*) FROM inventory{$where}");
	$count->execute($parameters);
	$total = (int) $count->fetchColumn();

	$list = $pdo->prepare(
		"SELECT id, name, sku, category, quantity, unit, min_stock_level, batch_number, expiry_date, updated_at
		 FROM inventory{$where}
		 ORDER BY name ASC, id ASC
		 LIMIT :limit OFFSET :offset"
	);
	foreach ($parameters as $key => $value) {
		$list->bindValue(':' . $key, $value, PDO::PARAM_STR);
	}
	$list->bindValue(':limit', $perPage, PDO::PARAM_INT);
	$list->bindValue(':offset', $offset, PDO::PARAM_INT);
	$list->execute();

	respond(200, [
		'data' => $list->fetchAll(),
		'pagination' => [
			'page' => $page,
			'per_page' => $perPage,
			'total' => $total,
			'total_pages' => $total === 0 ? 0 : (int) ceil($total / $perPage),
		],
	]);
} catch (Throwable $exception) {
	error_log('Inventory list endpoint error: ' . $exception->getMessage());
	respond(500, ['error' => 'Unable to retrieve inventory']);
}
