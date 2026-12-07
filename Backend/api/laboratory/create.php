<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function respond(int $status, array $body): never
{
	http_response_code($status);
	echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	header('Allow: POST');
	respond(405, ['success' => false, 'message' => 'Method not allowed']);
}

$input = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($input)) {
	respond(400, ['success' => false, 'message' => 'Request body must be valid JSON']);
}

$testName = trim((string)($input['test_name'] ?? ''));
$testCode = trim((string)($input['test_code'] ?? ''));
$description = trim((string)($input['description'] ?? ''));
$sampleType = trim((string)($input['sample_type'] ?? ''));
$turnaroundTime = trim((string)($input['turnaround_time'] ?? ''));
$price = $input['price'] ?? null;

if ($testName === '' || $testCode === '' || !is_numeric($price) || (float)$price < 0) {
	respond(422, [
		'success' => false,
		'message' => 'test_name and test_code are required; price must be a non-negative number',
	]);
}

if (strlen($testName) > 150 || strlen($testCode) > 50 || strlen($sampleType) > 100 || strlen($turnaroundTime) > 100) {
	respond(422, ['success' => false, 'message' => 'One or more fields exceed the allowed length']);
}

try {
	require_once __DIR__ . '/../../config/database.php';

	if (!isset($pdo) || !$pdo instanceof PDO) {
		throw new RuntimeException('Database connection is unavailable');
	}

	$statement = $pdo->prepare(
		'INSERT INTO laboratory_tests (test_name, test_code, description, sample_type, turnaround_time, price)
		 VALUES (:test_name, :test_code, :description, :sample_type, :turnaround_time, :price)'
	);
	$statement->execute([
		':test_name' => $testName,
		':test_code' => $testCode,
		':description' => $description !== '' ? $description : null,
		':sample_type' => $sampleType !== '' ? $sampleType : null,
		':turnaround_time' => $turnaroundTime !== '' ? $turnaroundTime : null,
		':price' => number_format((float)$price, 2, '.', ''),
	]);

	respond(201, [
		'success' => true,
		'message' => 'Laboratory test created',
		'data' => ['id' => (int)$pdo->lastInsertId()],
	]);
} catch (PDOException $exception) {
	if ($exception->getCode() === '23000') {
		respond(409, ['success' => false, 'message' => 'A laboratory test with this code already exists']);
	}
	error_log('Laboratory test creation failed: ' . $exception->getMessage());
	respond(500, ['success' => false, 'message' => 'Unable to create laboratory test']);
} catch (Throwable $exception) {
	error_log('Laboratory test creation failed: ' . $exception->getMessage());
	respond(500, ['success' => false, 'message' => 'Unable to create laboratory test']);
}
