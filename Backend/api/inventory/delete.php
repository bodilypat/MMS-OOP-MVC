<?php
declare(strict_types=1);

/**
 * Inventory delete endpoint (soft delete).
 * Expected inventory columns: id, is_active, updated_at, deleted_at, deleted_by.
 * Configure DB_DSN, DB_USER, and DB_PASSWORD in the server environment.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $body): never
{
	http_response_code($status);
	echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'DELETE') {
	header('Allow: DELETE');
	respond(405, ['error' => 'Method not allowed']);
}

session_start();
$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
$role = $_SESSION['role'] ?? '';
if (!$userId || !in_array($role, ['admin', 'inventory_manager'], true)) {
	respond(403, ['error' => 'Authentication and inventory permissions are required']);
}

$payload = json_decode(file_get_contents('php://input') ?: '{}', true);
$id = filter_var($payload['id'] ?? $_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
	respond(400, ['error' => 'A valid inventory id is required']);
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

	$pdo->beginTransaction();
	$statement = $pdo->prepare(
		'UPDATE inventory
		 SET is_active = 0, deleted_at = CURRENT_TIMESTAMP, deleted_by = :user_id,
			 updated_at = CURRENT_TIMESTAMP
		 WHERE id = :id AND is_active = 1'
	);
	$statement->execute(['user_id' => $userId, 'id' => $id]);

	if ($statement->rowCount() === 0) {
		$pdo->rollBack();
		respond(404, ['error' => 'Inventory item not found or already deleted']);
	}

	$pdo->commit();
	respond(200, ['message' => 'Inventory item deactivated', 'id' => $id]);
} catch (Throwable $exception) {
	if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
		$pdo->rollBack();
	}
	error_log('Inventory delete endpoint error: ' . $exception->getMessage());
	respond(500, ['error' => 'Unable to update inventory item']);
}
