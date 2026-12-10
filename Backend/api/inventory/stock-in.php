<!-- 
  OOP-MVC Medical Management System
  Inventory stock-in API Endpoint
  POST /Backend/api/inventory/stock-in.php?item_id=123
  Requires an Authorization header with a Bearer token matching INVENTORY_API_TOKEN
  in the server environment.
-->

<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $data): never
{
	http_response_code($status);
	echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	exit;
}

if ($_SERVER['REQUEST_METHOD'] ?? '' !== 'POST') {
	header('Allow: POST');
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

$quantity = $input['quantity'] ?? null;
if (!is_int($quantity) || $quantity <= 0) {
	respond(400, ['error' => 'quantity must be a positive integer']);
}

// At this point, $itemId and $quantity are validated and can be used for the stock-in operation.
// Implement the logic to update the inventory database accordingly.

// Example response (replace with actual implementation):
respond(200, [
	'message' => 'Stock-in successful',
	'item_id' => $itemId,
	'quantity' => $quantity,
]);







