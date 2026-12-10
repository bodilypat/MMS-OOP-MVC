<!-- 
  OOP-MVC Medical Management System
  Inventory movements API Endpoint
  GET /Backend/api/inventory/movements.php?item_id=123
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

if ($_SERVER['REQUEST_METHOD'] ?? '' !== 'GET') {
	header('Allow: GET');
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

// At this point, $itemId is validated and can be used to fetch inventory movements.
