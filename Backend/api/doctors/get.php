<!-- 
  get.php
  This file handles the API request to retrieve doctor information.
  Supports fetching a single doctor by ID or listing doctors with pagination.
-->
  
<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $body): never
{
	http_response_code($status);
	echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
	header('Allow: GET');
	respond(405, ['error' => 'Method not allowed']);
}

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

	$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
	if (isset($_GET['id']) && $id === false) {
		respond(400, ['error' => 'id must be a positive integer']);
	}

	if ($id !== null) {
		$statement = $pdo->prepare('SELECT id, name, specialty FROM doctors WHERE id = :id');
		$statement->execute(['id' => $id]);
		$doctor = $statement->fetch();
		if (!$doctor) {
			respond(404, ['error' => 'Doctor not found']);
		}
		respond(200, ['data' => $doctor]);
	}

	$limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
	$offset = filter_input(INPUT_GET, 'offset', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
	if ((isset($_GET['limit']) && $limit === false) || (isset($_GET['offset']) && $offset === false)) {
		respond(400, ['error' => 'limit must be 1–100 and offset must be a non-negative integer']);
	}
	$limit = $limit ?: 50;
	$offset = $offset ?: 0;

	$statement = $pdo->prepare('SELECT id, name, specialty FROM doctors ORDER BY name LIMIT :limit OFFSET :offset');
	$statement->bindValue(':limit', $limit, PDO::PARAM_INT);
	$statement->bindValue(':offset', $offset, PDO::PARAM_INT);
	$statement->execute();

	respond(200, ['data' => $statement->fetchAll(), 'limit' => $limit, 'offset' => $offset]);
} catch (Throwable $error) {
	error_log($error->getMessage());
	respond(500, ['error' => 'Internal server error']);
}
