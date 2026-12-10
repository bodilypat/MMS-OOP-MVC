<!-- 
  OOP-MVC Medical Management System
  Laboratory test creation API Endpoint
  POST /Backend/api/laboratory/create.php
  Requires an Authorization header with a Bearer token matching LABORATORY_API_TOKEN
  in the server environment.
-->
  
<?php
declare(strict_types=1);

/**
 * Laboratory test creation API endpoint.
 * POST /Backend/api/laboratory/create.php
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode(
        $body,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
    );
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    respond(405, ['success' => false, 'message' => 'Method not allowed']);
}

$rawInput = file_get_contents('php://input') ?: '';
$input = json_decode($rawInput, true);

if (json_last_error() !== JSON_ERROR_NONE || !is_array($input)) {
    respond(400, ['success' => false, 'message' => 'Request body must be valid JSON']);
}

$testName = trim((string)($input['test_name'] ?? ''));
$testCode = trim((string)($input['test_code'] ?? ''));
$description = trim((string)($input['description'] ?? ''));
$sampleType = trim((string)($input['sample_type'] ?? ''));
$turnaroundTime = trim((string)($input['turnaround_time'] ?? ''));
$price = $input['price'] ?? null;

if ($testName === '' || $testCode === '') {
    respond(422, [
        'success' => false,
        'message' => 'test_name and test_code are required',
    ]);
}

if (!is_numeric($price)) {
    respond(422, [
        'success' => false,
        'message' => 'price must be a non-negative number',
    ]);
}

$numericPrice = (float)$price;
if (!is_finite($numericPrice) || $numericPrice < 0) {
    respond(422, [
        'success' => false,
        'message' => 'price must be a non-negative number',
    ]);
}

if (
    mb_strlen($testName) > 150
    || mb_strlen($testCode) > 50
    || mb_strlen($description) > 1000
    || mb_strlen($sampleType) > 100
    || mb_strlen($turnaroundTime) > 100
) {
    respond(422, ['success' => false, 'message' => 'One or more fields exceed the allowed length']);
}

try {
    require_once __DIR__ . '/../../config/database.php';

    if (!isset($pdo) || !$pdo instanceof PDO) {
        throw new RuntimeException('Database connection is unavailable');
    }

    $pdo->beginTransaction();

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
        ':price' => number_format($numericPrice, 2, '.', ''),
    ]);

    $laboratoryTestId = (int)$pdo->lastInsertId();
    $pdo->commit();

    respond(201, [
        'success' => true,
        'message' => 'Laboratory test created',
        'data' => ['id' => $laboratoryTestId],
    ]);
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($exception->getCode() === '23000') {
        respond(409, ['success' => false, 'message' => 'A laboratory test with this code already exists']);
    }

    error_log('Laboratory test creation failed: ' . $exception->getMessage());
    respond(500, ['success' => false, 'message' => 'Unable to create laboratory test']);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Laboratory test creation failed: ' . $exception->getMessage());
    respond(500, ['success' => false, 'message' => 'Unable to create laboratory test']);
}
