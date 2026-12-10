<!-- 
  OOP-MVC Medical Management System
  Backend/api/prescriptions/cancel.php
  Handles API requests to cancel a prescription for the authenticated user.
-->
<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $data): void
{
	http_response_code($status);
	echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;
}

if ($_SERVER['REQUEST_METHOD'] ?? '' !== 'POST') {
	header('Allow: POST');
	respond(405, ['error' => 'Method not allowed']);
}

session_start([
	'cookie_httponly' => true,
	'cookie_samesite' => 'Strict',
]);

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
if (!$userId || $userId < 1) {
	respond(401, ['error' => 'Authentication required']);
}

$prescriptionId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$prescriptionId || $prescriptionId < 1) {
	respond(400, ['error' => 'A valid prescription id is required']);
}

try {
	require_once __DIR__ . '/../../config/database.php';
	if (!isset($pdo) || !$pdo instanceof PDO) {
		throw new RuntimeException('PDO connection is not configured');
	}

	$statement = $pdo->prepare('UPDATE prescriptions SET status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id AND user_id = :user_id');
	$statement->execute(['status' => 'cancelled', 'id' => $prescriptionId, 'user_id' => $userId]);

	if ($statement->rowCount() === 0) {
		$check = $pdo->prepare('SELECT 1 FROM prescriptions WHERE id = :id AND user_id = :user_id');
		$check->execute(['id' => $prescriptionId, 'user_id' => $userId]);
		if (!$check->fetchColumn()) {
			respond(404, ['error' => 'Prescription not found']);
		}
	}

	respond(200, ['message' => 'Prescription cancelled', 'id' => $prescriptionId]);
} catch (Throwable $exception) {
	error_log($exception->getMessage());
	respond(500, ['error' => 'Unable to cancel prescription']);
}
