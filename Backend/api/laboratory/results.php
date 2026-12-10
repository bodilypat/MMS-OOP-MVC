<!-- 
  OOP-MVC Medical Management System
  Laboratory test results API Endpoint
  GET /Backend/api/laboratory/results.php
  Requires an authenticated session with a user role of admin, doctor, or lab_technician.
-->
<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
function respond(int $status, array $data): never
{
	http_response_code($status);
	echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
}

session_start();

if (empty($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['admin', 'doctor', 'lab_technician'], true)) {
	respond(401, ['error' => 'Authentication required']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
	respond(405, ['error' => 'Method not allowed']);
}

try {
	$host = getenv('DB_HOST') ?: '127.0.0.1';
	$name = getenv('DB_NAME') ?: '';
	if ($name === '') {
		throw new RuntimeException('Database name is not configured');
	}

	$pdo = new PDO(
		"mysql:host={$host};dbname={$name};charset=utf8mb4",
		getenv('DB_USER') ?: '',
		getenv('DB_PASSWORD') ?: '',
		[
			PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
			PDO::ATTR_EMULATE_PREPARES => false,
			PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
		]
	);

	$statement = $pdo->query('SELECT * FROM laboratory_results');
	$results = $statement->fetchAll();
	respond(200, ['data' => $results]);
} catch (Throwable $e) {
	respond(500, ['error' => 'Internal server error']);
}


