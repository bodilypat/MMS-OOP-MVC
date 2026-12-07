<?php
declare(strict_types=1);

/**
 * Pharmacy creation endpoint: POST /api/pharmacy/create.php
 * Configure DB_DSN, DB_USER, DB_PASSWORD, and PHARMACY_API_KEY in the server environment.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $payload): never
{
	http_response_code($status);
	echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
	header('Allow: POST');
	respond(405, ['error' => 'Method not allowed']);
}

$apiKey = getenv('PHARMACY_API_KEY');
$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if (!$apiKey || !preg_match('/^Bearer\s+(.+)$/i', $authorization, $match)
	|| !hash_equals($apiKey, trim($match[1]))) {
	respond(401, ['error' => 'Unauthorized']);
}

$input = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($input) || json_last_error() !== JSON_ERROR_NONE) {
	respond(400, ['error' => 'Request body must be valid JSON']);
}

$fields = ['name', 'license_number', 'phone', 'email', 'address', 'city', 'state', 'postal_code'];
$values = [];
foreach ($fields as $field) {
	$value = $input[$field] ?? '';
	if (!is_string($value) && !is_numeric($value)) {
		respond(422, ['error' => 'Invalid field value', 'field' => $field]);
	}
	$values[$field] = trim((string)$value);
}

$errors = [];
if ($values['name'] === '' || strlen($values['name']) > 160) {
	$errors['name'] = 'Name is required and must be at most 160 characters';
}
if ($values['license_number'] === '' || strlen($values['license_number']) > 80) {
	$errors['license_number'] = 'License number is required and must be at most 80 characters';
}
if ($values['phone'] !== '' && strlen($values['phone']) > 40) {
	$errors['phone'] = 'Phone must be at most 40 characters';
}
if ($values['email'] !== '' && (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || strlen($values['email']) > 254)) {
	$errors['email'] = 'Email address is invalid';
}
foreach (['address', 'city', 'state', 'postal_code'] as $field) {
	if (strlen($values[$field]) > 255) {
		$errors[$field] = 'Must be at most 255 characters';
	}
}
if ($errors) {
	respond(422, ['error' => 'Validation failed', 'fields' => $errors]);
}

try {
	$dsn = getenv('DB_DSN');
	if (!$dsn) {
		throw new RuntimeException('DB_DSN is not configured');
	}
	$pdo = new PDO($dsn, getenv('DB_USER') ?: '', getenv('DB_PASSWORD') ?: '', [
		PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
		PDO::ATTR_EMULATE_PREPARES => false,
	]);
	$statement = $pdo->prepare(
		'INSERT INTO pharmacies (name, license_number, phone, email, address, city, state, postal_code, created_at) '
		. 'VALUES (:name, :license_number, :phone, :email, :address, :city, :state, :postal_code, CURRENT_TIMESTAMP)'
	);
	foreach ($fields as $field) {
		$statement->bindValue(':' . $field, $values[$field] !== '' ? $values[$field] : null);
	}
	$statement->execute();

	respond(201, ['data' => [
		'id' => $pdo->lastInsertId(),
		'name' => $values['name'],
		'license_number' => $values['license_number'],
		'phone' => $values['phone'] ?: null,
		'email' => $values['email'] ?: null,
		'address' => $values['address'] ?: null,
		'city' => $values['city'] ?: null,
		'state' => $values['state'] ?: null,
		'postal_code' => $values['postal_code'] ?: null,
	]]);
} catch (PDOException $exception) {
	error_log('Pharmacy creation failed: ' . $exception->getMessage());
	if ($exception->getCode() === '23000') {
		respond(409, ['error' => 'Pharmacy license number already exists']);
	}
	respond(500, ['error' => 'Unable to create pharmacy']);
} catch (Throwable $exception) {
	error_log('Pharmacy endpoint configuration error: ' . $exception->getMessage());
	respond(500, ['error' => 'Unable to create pharmacy']);
}
