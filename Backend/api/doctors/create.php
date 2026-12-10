<!-- 
  create.php
  This file handles the API request to create a new doctor.
-->
  
<?php
// OOP-MVC Medical Management System
// Handles doctor registration.
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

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

$rawInput = file_get_contents('php://input') ?: '';
try {
	$input = json_decode($rawInput, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $exception) {
	respond(400, ['error' => 'Request body must be valid JSON']);
}

if (!is_array($input)) {
	respond(400, ['error' => 'Request body must be a valid JSON object']);
}

$name = trim((string) ($input['name'] ?? ''));
$email = strtolower(trim((string) ($input['email'] ?? '')));
$phone = trim((string) ($input['phone'] ?? ''));
$specialization = trim((string) ($input['specialization'] ?? ''));
$licenseNumber = strtoupper(trim((string) ($input['license_number'] ?? '')));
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
		'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
		getenv('DB_HOST') ?: '127.0.0.1',
		getenv('DB_PORT') ?: '3306',
		getenv('DB_NAME') ?: 'medical_management'
	);
	$pdo = new PDO($dsn, getenv('DB_USER') ?: '', getenv('DB_PASSWORD') ?: '', [
		PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
		PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
		PDO::ATTR_EMULATE_PREPARES => false,
	]);

	// Check duplicates before insertion to provide field-specific feedback.
	$duplicate = $pdo->prepare('SELECT email, license_number FROM doctors WHERE email = :email OR license_number = :license LIMIT 1');
	$duplicate->execute([':email' => $email, ':license' => $licenseNumber]);
	$existing = $duplicate->fetch();
	if ($existing) {
		$fields = [];
		if (strtolower((string) $existing['email']) === $email) {
			$fields['email'] = 'Email is already registered';
		}
		if (strtoupper((string) $existing['license_number']) === $licenseNumber) {
			$fields['license_number'] = 'License number is already registered';
		}
		respond(409, ['error' => 'Doctor already exists', 'fields' => $fields ?: null]);
	}

	$passwordHash = password_hash($password, PASSWORD_DEFAULT);
	if (!is_string($passwordHash) || $passwordHash === '') {
		throw new RuntimeException('Unable to hash password');
	}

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
		':password_hash' => $passwordHash,
	]);

	respond(201, ['message' => 'Doctor created successfully', 'doctor' => [
		'id' => (int) $pdo->lastInsertId(),
		'name' => $name,
		'email' => $email,
		'phone' => $phone,
		'specialization' => $specialization,
		'license_number' => $licenseNumber,
	]]);
} catch (PDOException $exception) {
	if ($exception->errorInfo[0] === '23000' || $exception->getCode() === '23000') {
		respond(409, ['error' => 'Email or license number already exists']);
	}
	error_log('Doctor registration failed: ' . $exception->getMessage());
	respond(500, ['error' => 'Unable to register doctor']);
} catch (Throwable $exception) {
	error_log('Doctor registration failed: ' . $exception->getMessage());
	respond(500, ['error' => 'Unable to register doctor']);
}
