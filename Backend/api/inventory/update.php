<?php
declare(strict_types=1);

/**
 * Inventory update API
 * PUT/PATCH /Backend/api/inventory/update.php?item_id=123
 * Configure DB_DSN, DB_USER, DB_PASSWORD, and INVENTORY_API_TOKEN in the
 * server environment. Expected table: inventory(item_id, name, category,
 * quantity, unit, batch_number, expiry_date, updated_at).
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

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

$expectedToken = getenv('INVENTORY_API_TOKEN');
$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if (!$expectedToken || !preg_match('/^Bearer\s+(.+)$/i', $authorization, $match)
	|| !hash_equals($expectedToken, trim($match[1]))) {
	respond(401, ['error' => 'Unauthorized']);
}

$itemId = filter_var($_GET['item_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($itemId === false || $itemId === null) {
	respond(400, ['error' => 'A positive item_id query parameter is required']);
}

$input = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($input) || json_last_error() !== JSON_ERROR_NONE) {
	respond(400, ['error' => 'Request body must be a valid JSON object']);
}

$allowed = ['name', 'category', 'quantity', 'unit', 'batch_number', 'expiry_date'];
$updates = array_intersect_key($input, array_flip($allowed));
if ($updates === []) {
	respond(400, ['error' => 'Provide at least one supported field to update']);
}
if (array_key_exists('name', $updates) && (!is_string($updates['name']) || trim($updates['name']) === '')) {
	respond(400, ['error' => 'name must be a non-empty string']);
}
foreach (['category', 'unit', 'batch_number'] as $field) {
	if (array_key_exists($field, $updates) && $updates[$field] !== null && !is_string($updates[$field])) {
		respond(400, ['error' => "$field must be a string or null"]);
	}
}
if (array_key_exists('quantity', $updates) && (!is_int($updates['quantity']) || $updates['quantity'] < 0)) {
	respond(400, ['error' => 'quantity must be a non-negative integer']);
}
if (array_key_exists('expiry_date', $updates) && $updates['expiry_date'] !== null) {
	$date = is_string($updates['expiry_date']) ? DateTimeImmutable::createFromFormat('!Y-m-d', $updates['expiry_date']) : false;
	if (!$date || $date->format('Y-m-d') !== $updates['expiry_date']) {
		respond(400, ['error' => 'expiry_date must be YYYY-MM-DD or null']);
	}
}

try {
	$dsn = getenv('DB_DSN');
	if (!$dsn) {
		throw new RuntimeException('DB_DSN is not configured');
	}
	$pdo = new PDO($dsn, getenv('DB_USER') ?: '', getenv('DB_PASSWORD') ?: '', [
		PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
		PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
		PDO::ATTR_EMULATE_PREPARES => false,
	]);

	$set = [];
	foreach ($updates as $field => $_) {
		$set[] = "$field = :$field";
	}
	$set[] = 'updated_at = CURRENT_TIMESTAMP';
	$statement = $pdo->prepare('UPDATE inventory SET ' . implode(', ', $set) . ' WHERE item_id = :item_id');
	foreach ($updates as $field => $value) {
		$statement->bindValue(':' . $field, $field === 'name' ? trim($value) : $value);
	}
	$statement->bindValue(':item_id', $itemId, PDO::PARAM_INT);
	$statement->execute();

	$query = $pdo->prepare('SELECT item_id, name, category, quantity, unit, batch_number, expiry_date, updated_at FROM inventory WHERE item_id = :item_id');
	$query->execute(['item_id' => $itemId]);
	$item = $query->fetch();
	if (!$item) {
		respond(404, ['error' => 'Inventory item not found']);
	}
	respond(200, ['item' => $item]);
} catch (Throwable $e) {
	error_log('Inventory update error: ' . $e->getMessage());
	respond(500, ['error' => 'Unable to update inventory item']);
}
