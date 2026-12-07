<?php
declare(strict_types=1);

/**
 * PUT/PATCH /api/pharmacy/update.php
 * Updates an existing pharmacy. Configure DB_DSN, DB_USER and DB_PASSWORD.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $body): never
{
	http_response_code($status);
	echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
	header('Allow: PUT, PATCH, OPTIONS');
	http_response_code(204);
	exit;
}

if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['PUT', 'PATCH'], true)) {
	header('Allow: PUT, PATCH, OPTIONS');
	respond(405, ['success' => false, 'error' => 'Method not allowed']);
}

// This endpoint expects the application to establish an authenticated session.
session_start();
if (empty($_SESSION['user_id'])) {
	respond(401, ['success' => false, 'error' => 'Authentication required']);
}
if (!in_array($_SESSION['role'] ?? '', ['admin', 'pharmacy_manager'], true)) {
	respond(403, ['success' => false, 'error' => 'Insufficient permissions']);
}

$rawBody = file_get_contents('php://input');
$data = json_decode($rawBody ?: '', true);
if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE) {
	respond(400, ['success' => false, 'error' => 'Request body must be valid JSON']);
}

$id = filter_var($data['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($id === false || $id === null) {
	respond(422, ['success' => false, 'error' => 'A valid pharmacy id is required']);
}

$allowed = ['name', 'address', 'phone', 'email', 'license_number', 'status'];
$updates = array_intersect_key($data, array_flip($allowed));
if (!$updates) {
	respond(422, ['success' => false, 'error' => 'No editable fields were provided']);
}

$errors = [];
foreach ($updates as $field => $value) {
	if ($field === 'status') {
		if (!is_string($value) || !in_array($value, ['active', 'inactive'], true)) {
			$errors[$field] = 'Must be active or inactive';
		}
		continue;
	}

	if (!is_string($value)) {
		$errors[$field] = 'Must be a string';
		continue;
	}

	$value = trim($value);
	$maxLength = $field === 'address' ? 500 : 150;
	if ($value === '' || mb_strlen($value) > $maxLength) {
		$errors[$field] = "Must contain 1 to {$maxLength} characters";
		continue;
	}
	if ($field === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
		$errors[$field] = 'Must be a valid email address';
		continue;
	}
	if ($field === 'phone' && !preg_match('/^[+0-9().\- ]{7,30}$/', $value)) {
		$errors[$field] = 'Must be a valid phone number';
		continue;
	}
	$updates[$field] = $value;
}

if ($errors) {
	respond(422, ['success' => false, 'error' => 'Validation failed', 'fields' => $errors]);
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

	$set = [];
	foreach (array_keys($updates) as $field) {
		$set[] = "`{$field}` = :{$field}";
	}
	$set[] = '`updated_at` = CURRENT_TIMESTAMP';

	$statement = $pdo->prepare(
		'UPDATE pharmacies SET ' . implode(', ', $set) . ' WHERE id = :id'
	);
	foreach ($updates as $field => $value) {
		$statement->bindValue(':' . $field, $value, PDO::PARAM_STR);
	}
	$statement->bindValue(':id', $id, PDO::PARAM_INT);
	$statement->execute();

	if ($statement->rowCount() === 0) {
		$check = $pdo->prepare('SELECT id FROM pharmacies WHERE id = :id');
		$check->execute(['id' => $id]);
		if (!$check->fetch()) {
			respond(404, ['success' => false, 'error' => 'Pharmacy not found']);
		}
	}

	respond(200, ['success' => true, 'message' => 'Pharmacy updated']);
} catch (Throwable $exception) {
	error_log('Pharmacy update failed: ' . $exception->getMessage());
	respond(500, ['success' => false, 'error' => 'Unable to update pharmacy']);
}
