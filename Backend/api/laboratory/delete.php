<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $data): never
{
	http_response_code($status);
	echo json_encode($data, JSON_UNESCAPED_SLASHES);
	exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
	header('Allow: DELETE');
	respond(405, ['error' => 'Method not allowed']);
}

session_start();
if (empty($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['admin', 'lab_technician'], true)) {
	respond(401, ['error' => 'Unauthorized']);
}

$csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (empty($_SESSION['csrf_token']) || !hash_equals((string) $_SESSION['csrf_token'], $csrfToken)) {
	respond(403, ['error' => 'Invalid CSRF token']);
}

$payload = json_decode(file_get_contents('php://input') ?: '', true);
$id = $payload['id'] ?? $_GET['id'] ?? null;
if (!is_scalar($id) || filter_var($id, FILTER_VALIDATE_INT) === false || (int) $id < 1) {
	respond(400, ['error' => 'A valid laboratory record id is required']);
}

try {
	$pdo = new PDO(
		sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', getenv('DB_HOST') ?: 'localhost', getenv('DB_NAME') ?: 'medical_management'),
		getenv('DB_USER') ?: '',
		getenv('DB_PASSWORD') ?: '',
		[PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
	);

	$statement = $pdo->prepare('DELETE FROM laboratory_tests WHERE id = :id');
	$statement->execute(['id' => (int) $id]);

	if ($statement->rowCount() === 0) {
		respond(404, ['error' => 'Laboratory record not found']);
	}

	respond(200, ['message' => 'Laboratory record deleted']);
} catch (Throwable $exception) {
	error_log('Laboratory delete failed: ' . $exception->getMessage());
	respond(500, ['error' => 'Unable to delete laboratory record']);
}
