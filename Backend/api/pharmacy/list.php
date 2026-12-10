<?php
declare(strict_types=1);
/**
 * OOP-MVC Medical Management System
 * Backend/api/pharmacy/list.php
 * Handles API requests to list pharmacies.
 */

/**
 * GET /api/pharmacy/list.php
 *
 * Required environment variables: DB_DSN, DB_USER, DB_PASSWORD
 * Expected table: pharmacies(id, name, address, phone, email, license_number,
 *                            status, created_at)
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $body): never
{
	http_response_code($status);
	echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
}

function positiveInteger(string $name, int $default, int $maximum = PHP_INT_MAX): int
{
	if (!isset($_GET[$name]) || $_GET[$name] === '') {
		return $default;
	}

	$value = $_GET[$name];
	if (!is_string($value) && !is_int($value)) {
		respond(400, ['success' => false, 'error' => 'Invalid ' . $name]);
	}

	if (!preg_match('/^[1-9][0-9]*$/', (string) $value)) {
		respond(400, ['success' => false, 'error' => 'Invalid ' . $name]);
	}

	$integer = filter_var($value, FILTER_VALIDATE_INT, [
		'options' => ['min_range' => 1, 'max_range' => $maximum],
	]);
	if ($integer === false) {
		respond(400, ['success' => false, 'error' => 'Invalid ' . $name]);
	}

	return $integer;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
	header('Allow: GET');
	respond(405, ['success' => false, 'error' => 'Method not allowed']);
}

$page = positiveInteger('page', 1);
$limit = positiveInteger('limit', 20, 100);

$searchValue = $_GET['search'] ?? '';
if (!is_string($searchValue)) {
	respond(400, ['success' => false, 'error' => 'Invalid search']);
}

$search = trim($searchValue);
if (strlen($search) > 100) {
	respond(400, ['success' => false, 'error' => 'Search must be 100 characters or fewer']);
}

$offset = ($page - 1) * $limit;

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

	$where = 'WHERE status = :status';
	$params = ['status' => 'active'];
	if ($search !== '') {
		$where .= ' AND (name LIKE :search ESCAPE \'!\' OR address LIKE :search ESCAPE \'!\''
			. ' OR phone LIKE :search ESCAPE \'!\' OR email LIKE :search ESCAPE \'!\''
			. ' OR license_number LIKE :search ESCAPE \'!\')';
		$escapedSearch = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
		$params['search'] = '%' . $escapedSearch . '%';
	}

	$count = $pdo->prepare("SELECT COUNT(*) FROM pharmacies $where");
	$count->execute($params);
	$total = (int) $count->fetchColumn();

	$query = $pdo->prepare(
		"SELECT id, name, address, phone, email, license_number, created_at
		 FROM pharmacies $where
		 ORDER BY name ASC
		 LIMIT :limit OFFSET :offset"
	);
	foreach ($params as $key => $value) {
		$query->bindValue(':' . $key, $value, PDO::PARAM_STR);
	}
	$query->bindValue(':limit', $limit, PDO::PARAM_INT);
	$query->bindValue(':offset', $offset, PDO::PARAM_INT);
	$query->execute();

	respond(200, [
		'success' => true,
		'data' => $query->fetchAll(),
		'pagination' => [
			'page' => $page,
			'limit' => $limit,
			'total' => $total,
			'pages' => $total === 0 ? 0 : (int) ceil($total / $limit),
		],
	]);
} catch (Throwable $error) {
	error_log('Pharmacy list endpoint failed: ' . $error->getMessage());
	respond(500, ['success' => false, 'error' => 'Internal server error']);
}
