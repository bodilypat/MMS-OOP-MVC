<?php
declare(strict_types=1);

/**
 * Pharmacy medicine lookup endpoint.
 * Configure DB_DSN, DB_USER, DB_PASSWORD, and PHARMACY_API_TOKEN in the server
 * environment. Expected table: medicines(id, name, generic_name, strength,
 * form, price, stock_quantity, updated_at).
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

$token = getenv('PHARMACY_API_TOKEN');
$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if (!$token || !preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)
	|| !hash_equals($token, trim($matches[1]))) {
	respond(401, ['error' => 'Unauthorized']);
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]) ?: 25;
$query = trim((string) ($_GET['q'] ?? ''));

if (isset($_GET['id']) && $id === false) {
	respond(400, ['error' => 'id must be a positive integer']);
}
if (strlen($query) > 100) {
	respond(400, ['error' => 'q must be 100 characters or fewer']);
}

try {
	$dsn = getenv('DB_DSN');
	if (!$dsn) {
		throw new RuntimeException('Missing database configuration');
	}
	$pdo = new PDO($dsn, getenv('DB_USER') ?: '', getenv('DB_PASSWORD') ?: '', [
		PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
		PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
		PDO::ATTR_EMULATE_PREPARES => false,
	]);

	$columns = 'id, name, generic_name, strength, form, price, stock_quantity, updated_at';
	if ($id !== false && $id !== null) {
		$stmt = $pdo->prepare("SELECT $columns FROM medicines WHERE id = :id");
		$stmt->execute(['id' => $id]);
		$medicine = $stmt->fetch();
		if (!$medicine) {
			respond(404, ['error' => 'Medicine not found']);
		}
		respond(200, ['data' => $medicine]);
	}

	$where = '';
	$params = [];
	if ($query !== '') {
		$where = ' WHERE name LIKE :query OR generic_name LIKE :query';
		$params['query'] = '%' . $query . '%';
	}
	$count = $pdo->prepare('SELECT COUNT(*) FROM medicines' . $where);
	$count->execute($params);
	$total = (int) $count->fetchColumn();

	$stmt = $pdo->prepare("SELECT $columns FROM medicines$where ORDER BY name LIMIT :limit OFFSET :offset");
	foreach ($params as $key => $value) {
		$stmt->bindValue(':' . $key, $value, PDO::PARAM_STR);
	}
	$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
	$stmt->bindValue(':offset', ($page - 1) * $limit, PDO::PARAM_INT);
	$stmt->execute();

	respond(200, [
		'data' => $stmt->fetchAll(),
		'pagination' => [
			'page' => $page,
			'limit' => $limit,
			'total' => $total,
			'pages' => (int) ceil($total / $limit),
		],
	]);
} catch (Throwable $e) {
	error_log('Pharmacy API error: ' . $e->getMessage());
	respond(500, ['error' => 'Internal server error']);
}
