<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $data): never
{
	http_response_code($status);
	echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
}

if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['PUT', 'PATCH'], true)) {
	header('Allow: PUT, PATCH');
	respond(405, ['error' => 'Method not allowed']);
}

session_start();
if (empty($_SESSION['user_id']) || !in_array($_SESSION['role'] ?? '', ['admin', 'doctor', 'lab_technician'], true)) {
	respond(401, ['error' => 'Authentication required']);
}

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
	respond(400, ['error' => 'Request body must be valid JSON']);
}

$id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) {
	respond(422, ['error' => 'A valid laboratory result id is required']);
}

$fields = ['test_name', 'result_value', 'unit', 'reference_range', 'status', 'notes', 'performed_at'];
$sets = [];
$params = [];
foreach ($fields as $field) {
	if (!array_key_exists($field, $data)) {
		continue;
	}
	$value = $data[$field];
	if ($value !== null && !is_string($value) && !is_numeric($value)) {
		respond(422, ['error' => "Invalid value for {$field}"]);
	}
	$value = $value === null ? null : trim((string) $value);
	if ($value !== null && strlen($value) > 2000) {
		respond(422, ['error' => "Value for {$field} is too long"]);
	}
	if ($field === 'status' && $value !== null && !in_array($value, ['pending', 'completed', 'verified', 'cancelled'], true)) {
		respond(422, ['error' => 'Invalid status']);
	}
	$sets[] = "`{$field}` = ?";
	$params[] = $value;
}

if (!$sets) {
	respond(422, ['error' => 'Provide at least one field to update']);
}

try {
	$host = getenv('DB_HOST') ?: '127.0.0.1';
	$name = getenv('DB_NAME') ?: '';
	$pdo = new PDO(
		"mysql:host={$host};dbname={$name};charset=utf8mb4",
		getenv('DB_USER') ?: '',
		getenv('DB_PASSWORD') ?: '',
		[PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
	);

	$params[] = $id;
	$query = 'UPDATE laboratory_results SET ' . implode(', ', $sets) . ', updated_at = CURRENT_TIMESTAMP WHERE id = ?';
	$statement = $pdo->prepare($query);
	$statement->execute($params);

	if ($statement->rowCount() === 0) {
		$check = $pdo->prepare('SELECT id FROM laboratory_results WHERE id = ?');
		$check->execute([$id]);
		if (!$check->fetch()) {
			respond(404, ['error' => 'Laboratory result not found']);
		}
	}

	respond(200, ['message' => 'Laboratory result updated successfully', 'id' => (int) $id]);
} catch (Throwable $e) {
	error_log('Laboratory result update failed: ' . $e->getMessage());
	respond(500, ['error' => 'Unable to update laboratory result']);
}
