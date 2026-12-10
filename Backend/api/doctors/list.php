<!-- 
 OOP-MVC Medical Management System
  This file handles the API Endpoint request to list doctors.
-->

<?php
declare(strict_types=1);

/**
 * GET /api/doctors/list.php
 * Query parameters: page (default 1), limit (default 20, max 100), search.
 * Configure DB_DSN, DB_USER, and DB_PASSWORD in the server environment.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $payload): never
{
	http_response_code($status);
	echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
	header('Allow: GET');
	respond(405, ['error' => 'Method not allowed']);
}

$rawSearch = $_GET['search'] ?? '';
if (!is_string($rawSearch)) {
	respond(400, ['error' => 'Search must be a string']);
}
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
$limit = filter_var($_GET['limit'] ?? 20, FILTER_VALIDATE_INT);
$search = trim($rawSearch);
if ($page === false || $page < 1 || $limit === false || $limit < 1 || $limit > 100) {
	respond(400, ['error' => 'Invalid pagination parameters']);
}
if ($page - 1 > intdiv(PHP_INT_MAX, $limit)) {
	respond(400, ['error' => 'Page is too large']);
}
if (strlen($search) > 100) {
	respond(400, ['error' => 'Search must be 100 characters or fewer']);
}

$dsn = getenv('DB_DSN');
if (!$dsn) {
	respond(500, ['error' => 'Database is not configured']);
}

try {
	$pdo = new PDO($dsn, getenv('DB_USER') ?: '', getenv('DB_PASSWORD') ?: '', [
		PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
		PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
		PDO::ATTR_EMULATE_PREPARES => false,
	]);

	$where = '';
	$params = [];
	if ($search !== '') {
		// Escape LIKE metacharacters so search text is matched literally.
		$pattern = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
		$where = " WHERE name LIKE :name ESCAPE '!' OR specialty LIKE :specialty ESCAPE '!'";
		$params = [':name' => $pattern, ':specialty' => $pattern];
	}

	$count = $pdo->prepare('SELECT COUNT(*) FROM doctors' . $where);
	$count->execute($params);
	$total = (int) $count->fetchColumn();

	$query = $pdo->prepare(
		'SELECT id, name, specialty, qualification FROM doctors' . $where .
		' ORDER BY name ASC, id ASC LIMIT :limit OFFSET :offset'
	);
	foreach ($params as $key => $value) {
		$query->bindValue($key, $value, PDO::PARAM_STR);
	}
	$query->bindValue(':limit', $limit, PDO::PARAM_INT);
	$query->bindValue(':offset', ($page - 1) * $limit, PDO::PARAM_INT);
	$query->execute();

	respond(200, [
		'data' => $query->fetchAll(),
		'pagination' => [
			'page' => $page,
			'limit' => $limit,
			'total' => $total,
			'pages' => (int) ceil($total / $limit),
		],
	]);
} catch (Throwable $exception) {
	error_log('Doctor list API error: ' . $exception->getMessage());
	respond(500, ['error' => 'Unable to retrieve doctors']);
}
