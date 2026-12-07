<?php
declare(strict_types=1);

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
$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if (!$expectedToken || !preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)
	|| !hash_equals($expectedToken, trim($matches[1]))) {
	respond(401, ['error' => 'Unauthorized']);
}

$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$perPage = filter_input(INPUT_GET, 'per_page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 25;
$perPage = min($perPage, 100);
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
		$conditions[] = '(name LIKE :search OR sku LIKE :search OR batch_number LIKE :search)';
		$parameters['search'] = '%' . $search . '%';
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
		 ORDER BY name ASC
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
			'total_pages' => (int) ceil($total / $perPage),
		],
	]);
} catch (Throwable $exception) {
	error_log('Inventory list endpoint error: ' . $exception->getMessage());
	respond(500, ['error' => 'Unable to retrieve inventory']);
}
