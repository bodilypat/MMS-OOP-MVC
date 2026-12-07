<?php
declare(strict_types=1);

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

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
	header('Allow: GET');
	respond(405, ['success' => false, 'error' => 'Method not allowed']);
}

$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, [
	'options' => ['default' => 1, 'min_range' => 1],
]);
$limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT, [
	'options' => ['default' => 20, 'min_range' => 1, 'max_range' => 100],
]);

if ($page === false || $limit === false) {
	respond(400, ['success' => false, 'error' => 'Invalid page or limit']);
}

$search = trim((string) ($_GET['search'] ?? ''));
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

	$where = "WHERE status = 'active'";
	$params = [];
	if ($search !== '') {
		$where .= ' AND (name LIKE :search OR address LIKE :search OR license_number LIKE :search)';
		$params['search'] = '%' . addcslashes($search, '%_\\') . '%';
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
			'pages' => (int) ceil($total / $limit),
		],
	]);
} catch (Throwable $error) {
	error_log('Pharmacy list endpoint failed: ' . $error->getMessage());
	respond(500, ['success' => false, 'error' => 'Internal server error']);
}
