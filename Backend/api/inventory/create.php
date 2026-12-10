<?php
declare(strict_types=1);

// OOP-MVC Medical Management System
// Backend/api/inventory/create.php
// Creates a new inventory item.

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $body): never
{
	http_response_code($status);
	echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
	header('Allow: POST');
	respond(405, ['error' => 'Method not allowed']);
}

$rawBody = file_get_contents('php://input');
$data = json_decode($rawBody ?: '', true);
if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
	respond(400, ['error' => 'Request body must be valid JSON']);
}

$name = trim((string)($data['name'] ?? ''));
$sku = trim((string)($data['sku'] ?? ''));
$category = trim((string)($data['category'] ?? ''));
$unit = trim((string)($data['unit'] ?? ''));
$quantity = filter_var($data['quantity'] ?? null, FILTER_VALIDATE_INT);
$reorderLevel = filter_var($data['reorder_level'] ?? 0, FILTER_VALIDATE_INT);
$unitPrice = $data['unit_price'] ?? 0;
$expiryDate = $data['expiry_date'] ?? null;
$batchNumber = isset($data['batch_number']) ? trim((string)$data['batch_number']) : null;

if ($name === '' || $sku === '' || $category === '' || $unit === '') {
	respond(422, ['error' => 'name, sku, category, and unit are required']);
}
if (strlen($name) > 200 || strlen($sku) > 100 || strlen($category) > 100 || strlen($unit) > 50) {
	respond(422, ['error' => 'One or more text fields exceed the allowed length']);
}
if ($quantity === false || $quantity < 0 || $reorderLevel === false || $reorderLevel < 0) {
	respond(422, ['error' => 'quantity and reorder_level must be non-negative integers']);
}
if (!is_numeric($unitPrice)) {
	respond(422, ['error' => 'unit_price must be a non-negative number']);
}
$unitPriceValue = (float)$unitPrice;
if (!is_finite($unitPriceValue) || $unitPriceValue < 0) {
	respond(422, ['error' => 'unit_price must be a non-negative number']);
}
if ($expiryDate !== null) {
	$expiryDate = trim((string)$expiryDate);
	$date = DateTimeImmutable::createFromFormat('!Y-m-d', $expiryDate);
	if ($expiryDate === '' || !$date || $date->format('Y-m-d') !== $expiryDate) {
		respond(422, ['error' => 'expiry_date must use YYYY-MM-DD format']);
	}
} else {
	$expiryDate = null;
}
if ($batchNumber !== null) {
	$batchNumber = $batchNumber !== '' ? $batchNumber : null;
	if ($batchNumber !== null && strlen($batchNumber) > 100) {
		respond(422, ['error' => 'batch_number exceeds the allowed length']);
	}
}

$dsn = getenv('DB_DSN');
if (!$dsn) {
	respond(500, ['error' => 'Database is not configured']);
}

try {
	$pdo = new PDO($dsn, getenv('DB_USER') ?: '', getenv('DB_PASSWORD') ?: '', [
		PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
		PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
		PDO::ATTR_EMULATE_PREPARES => false,
	]);

	$statement = $pdo->prepare(
		'INSERT INTO inventory (name, sku, category, quantity, unit, reorder_level, unit_price, expiry_date, batch_number)
		 VALUES (:name, :sku, :category, :quantity, :unit, :reorder_level, :unit_price, :expiry_date, :batch_number)'
	);
	$statement->execute([
		':name' => $name,
		':sku' => $sku,
		':category' => $category,
		':quantity' => $quantity,
		':unit' => $unit,
		':reorder_level' => $reorderLevel,
		':unit_price' => number_format($unitPriceValue, 2, '.', ''),
		':expiry_date' => $expiryDate,
		':batch_number' => $batchNumber,
	]);

	respond(201, [
		'message' => 'Inventory item created',
		'item' => [
			'id' => (int)$pdo->lastInsertId(),
			'name' => $name,
			'sku' => $sku,
			'category' => $category,
			'quantity' => $quantity,
			'unit' => $unit,
			'reorder_level' => $reorderLevel,
			'unit_price' => $unitPriceValue,
			'expiry_date' => $expiryDate,
			'batch_number' => $batchNumber,
		],
	]);
} catch (PDOException $exception) {
	if ($exception->getCode() === '23000') {
		respond(409, ['error' => 'An inventory item with this SKU or batch already exists']);
	}
	error_log('Inventory create failed: ' . $exception->getMessage());
	respond(500, ['error' => 'Unable to create inventory item']);
}
