<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $body): never
{
	http_response_code($status);
	echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	header('Allow: POST');
	respond(405, ['error' => 'Method not allowed']);
}

$input = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($input)) {
	respond(400, ['error' => 'Request body must be valid JSON']);
}

$name = trim((string) ($input['name'] ?? ''));
$email = strtolower(trim((string) ($input['email'] ?? '')));
$phone = trim((string) ($input['phone'] ?? ''));
$specialization = trim((string) ($input['specialization'] ?? ''));
$licenseNumber = trim((string) ($input['license_number'] ?? ''));
$password = (string) ($input['password'] ?? '');

$errors = [];
if ($name === '' || mb_strlen($name) > 150) {
	$errors['name'] = 'Name is required and must be at most 150 characters';
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
	$errors['email'] = 'A valid email address is required';
}
if ($phone === '' || mb_strlen($phone) > 30) {
	$errors['phone'] = 'Phone is required and must be at most 30 characters';
}
if ($specialization === '' || mb_strlen($specialization) > 120) {
	$errors['specialization'] = 'Specialization is required and must be at most 120 characters';
}
if ($licenseNumber === '' || mb_strlen($licenseNumber) > 80) {
	$errors['license_number'] = 'License number is required and must be at most 80 characters';
}
if (strlen($password) < 12 || strlen($password) > 200) {
	$errors['password'] = 'Password must be between 12 and 200 characters';
}
if ($errors !== []) {
	respond(422, ['error' => 'Validation failed', 'fields' => $errors]);
}

try {
	$dsn = sprintf(
		'mysql:host=%s;dbname=%s;charset=utf8mb4',
		getenv('DB_HOST') ?: '127.0.0.1',
		getenv('DB_NAME') ?: 'medical_management'
	);
	$pdo = new PDO($dsn, getenv('DB_USER') ?: '', getenv('DB_PASSWORD') ?: '', [
		PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
		PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
		PDO::ATTR_EMULATE_PREPARES => false,
	]);

	$stmt = $pdo->prepare(
		'INSERT INTO doctors (name, email, phone, specialization, license_number, password_hash) '
		. 'VALUES (:name, :email, :phone, :specialization, :license_number, :password_hash)'
	);
	$stmt->execute([
		':name' => $name,
		':email' => $email,
		':phone' => $phone,
		':specialization' => $specialization,
		':license_number' => $licenseNumber,
		':password_hash' => password_hash($password, PASSWORD_DEFAULT),
	]);

	respond(201, ['message' => 'Doctor created', 'doctor' => [
		'id' => (int) $pdo->lastInsertId(),
		'name' => $name,
		'email' => $email,
		'phone' => $phone,
		'specialization' => $specialization,
		'license_number' => $licenseNumber,
	]]);
} catch (PDOException $exception) {
	if ($exception->getCode() === '23000') {
		respond(409, ['error' => 'Email or license number already exists']);
	}
	error_log('Doctor creation failed: ' . $exception->getMessage());
	respond(500, ['error' => 'Unable to create doctor']);
}
