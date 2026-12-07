<?php
declare(strict_types=1);

// Backend/api/prescriptions/update.php
header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $data): void
{
	http_response_code($status);
	echo json_encode($data, JSON_UNESCAPED_SLASHES);
	exit;
}

if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['PUT', 'PATCH'], true)) {
	header('Allow: PUT, PATCH');
	respond(405, ['error' => 'Method not allowed']);
}

session_start();
$userId = $_SESSION['user_id'] ?? null;
if (!$userId) {
	respond(401, ['error' => 'Authentication required']);
}

$prescriptionId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$prescriptionId || $prescriptionId < 1) {
	respond(400, ['error' => 'A valid prescription id is required']);
}

$body = json_decode(file_get_contents('php://input'), true);
if (!is_array($body) || json_last_error() !== JSON_ERROR_NONE) {
	respond(400, ['error' => 'Request body must be valid JSON']);
}

$allowed = ['medication_name', 'dosage', 'frequency', 'instructions', 'start_date', 'end_date', 'status'];
$updates = array_intersect_key($body, array_flip($allowed));
if (!$updates) {
	respond(400, ['error' => 'No updatable fields provided']);
}

foreach (['medication_name', 'dosage', 'frequency', 'instructions', 'status'] as $field) {
	if (array_key_exists($field, $updates) && $updates[$field] !== null && !is_string($updates[$field])) {
		respond(422, ['error' => "$field must be a string or null"]);
	}
}
foreach (['start_date', 'end_date'] as $field) {
	if (isset($updates[$field])) {
		$date = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $updates[$field]);
		if (!$date || $date->format('Y-m-d') !== $updates[$field]) {
			respond(422, ['error' => "$field must use YYYY-MM-DD format"]);
		}
	}
}
if (isset($updates['status']) && !in_array($updates['status'], ['active', 'paused', 'completed', 'cancelled'], true)) {
	respond(422, ['error' => 'Invalid prescription status']);
}

try {
	// database.php should initialize a PDO connection in $pdo.
	require_once __DIR__ . '/../../config/database.php';
	if (!isset($pdo) || !$pdo instanceof PDO) {
		throw new RuntimeException('PDO connection is not configured');
	}

	$assignments = [];
	$params = ['id' => $prescriptionId, 'user_id' => $userId];
	foreach ($updates as $field => $value) {
		$assignments[] = "$field = :$field";
		$params[$field] = $value;
	}
	$assignments[] = 'updated_at = CURRENT_TIMESTAMP';

	$sql = 'UPDATE prescriptions SET ' . implode(', ', $assignments)
		. ' WHERE id = :id AND user_id = :user_id';
	$statement = $pdo->prepare($sql);
	$statement->execute($params);

	if ($statement->rowCount() === 0) {
		$check = $pdo->prepare('SELECT 1 FROM prescriptions WHERE id = :id AND user_id = :user_id');
		$check->execute(['id' => $prescriptionId, 'user_id' => $userId]);
		if (!$check->fetchColumn()) {
			respond(404, ['error' => 'Prescription not found']);
		}
	}

	respond(200, ['message' => 'Prescription updated', 'id' => $prescriptionId]);
} catch (Throwable $exception) {
	error_log($exception->getMessage());
	respond(500, ['error' => 'Unable to update prescription']);
}
