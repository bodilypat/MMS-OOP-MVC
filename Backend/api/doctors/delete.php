<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $payload): void
{
	http_response_code($status);
	echo json_encode($payload);
	exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
	header('Allow: DELETE');
	respond(405, ['error' => 'Method not allowed']);
}

$input = json_decode(file_get_contents('php://input') ?: '', true);
$id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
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

	$statement = $pdo->prepare('DELETE FROM doctors WHERE id = :id');
	$statement->execute(['id' => $id]);

	if ($statement->rowCount() === 0) {
		respond(404, ['error' => 'Doctor not found']);
	}

	respond(200, ['message' => 'Doctor deleted successfully']);
} catch (Throwable $exception) {
	error_log($exception->getMessage());
	respond(500, ['error' => 'Unable to delete doctor']);
}
