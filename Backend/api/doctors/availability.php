<!-- 
  OOP-MVC Medical Management System
  Backend/api/doctors/availability.php
  This file handles the API Endpoint request to check a doctor's availability.
-->
<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $payload): void
{
	http_response_code($status);
	echo json_encode($payload);
	exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
	header('Allow: GET');
	respond(405, ['error' => 'Method not allowed']);
}

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id < 1) {
	respond(400, ['error' => 'A valid doctor id is required']);
}

$host = getenv('DB_HOST');
$name = getenv('DB_NAME');
$user = getenv('DB_USER');
$password = getenv('DB_PASS');

if (!$host || !$name || $user === false || $password === false) {
	respond(500, ['error' => 'Database configuration is unavailable']);
}

try {
	$pdo = new PDO(
		"mysql:host={$host};dbname={$name};charset=utf8mb4",
		$user,
		$password,
		[
			PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
			PDO::ATTR_EMULATE_PREPARES => false,
		]
	);

	$statement = $pdo->prepare(
		'SELECT available FROM doctors WHERE id = :id AND archived_at IS NULL'
	);
	$statement->execute(['id' => $id]);

	$available = $statement->fetchColumn();
	if ($available === false) {
		respond(404, ['error' => 'Doctor not found']);
	}

	respond(200, ['available' => (bool)$available]);
} catch (Throwable $exception) {
	error_log($exception->getMessage());
	respond(500, ['error' => 'Unable to check doctor availability']);
}
