<?php
declare(strict_types=1);

/**
 * POST /api/appointments/delete.php
 * Expects a JSON body: {"id": 123}
 * Cancels an appointment rather than removing its medical record.
 */

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $body): never
{
	http_response_code($status);
	echo json_encode($body, JSON_UNESCAPED_SLASHES);
	exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	header('Allow: POST');
	respond(405, ['error' => 'Method not allowed']);
}

session_start();
$role = $_SESSION['role'] ?? null;
if (!in_array($role, ['admin', 'receptionist'], true)) {
	respond(403, ['error' => 'Not authorized']);
}

$payload = json_decode(file_get_contents('php://input'), true);
$id = $payload['id'] ?? null;
if (!is_int($id) && !(is_string($id) && ctype_digit($id))) {
	respond(400, ['error' => 'A valid appointment id is required']);
}
$id = (int) $id;
if ($id < 1) {
	respond(400, ['error' => 'A valid appointment id is required']);
}

try {
	// Configure DB_DSN, DB_USER, and DB_PASSWORD in the server environment.
	$pdo = new PDO(
		getenv('DB_DSN') ?: '',
		getenv('DB_USER') ?: '',
		getenv('DB_PASSWORD') ?: '',
		[
			PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
			PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
			PDO::ATTR_EMULATE_PREPARES => false,
		]
	);

	$statement = $pdo->prepare(
		"UPDATE appointments SET status = 'cancelled' WHERE id = :id AND status <> 'cancelled'"
	);
	$statement->execute(['id' => $id]);

	if ($statement->rowCount() === 0) {
		respond(404, ['error' => 'Appointment not found or already cancelled']);
	}

	respond(200, ['message' => 'Appointment cancelled']);
} catch (Throwable $exception) {
	error_log('Appointment cancellation failed: ' . $exception->getMessage());
	respond(500, ['error' => 'Unable to cancel appointment']);
}
