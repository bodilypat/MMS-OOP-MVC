<?php
declare(strict_types=1);

/**
 * Inventory stock API
 *
 * Expected table: inventory_stock (
 *   id BIGINT PRIMARY KEY AUTO_INCREMENT,
 *   item_name VARCHAR(255) NOT NULL,
 *   sku VARCHAR(100) NOT NULL UNIQUE,
 *   quantity INT NOT NULL DEFAULT 0,
 *   unit VARCHAR(50) NOT NULL,
 *   reorder_level INT NOT NULL DEFAULT 0,
 *   expiry_date DATE NULL,
 *   created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 *   updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
 * )
 * Configure DB_DSN, DB_USER, DB_PASSWORD, and INVENTORY_API_TOKEN in the
 * environment. Requests must send Authorization: Bearer <token>.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function requestBody(): array
{
    $raw = file_get_contents('php://input');
    $decoded = json_decode($raw === false ? '' : $raw, true);
    if (!is_array($decoded)) {
        respond(400, ['error' => 'Request body must be a valid JSON object.']);
    }
    return $decoded;
}

function requiredString(array $input, string $key, int $maxLength): string
{
    $value = $input[$key] ?? null;
    if (!is_string($value) || trim($value) === '' || strlen(trim($value)) > $maxLength) {
        respond(422, ['error' => "$key must be a non-empty string of at most $maxLength characters."]);
    }
    return trim($value);
}

function nonNegativeInt(array $input, string $key): int
{
    $value = filter_var($input[$key] ?? null, FILTER_VALIDATE_INT);
    if ($value === false || $value < 0) {
        respond(422, ['error' => "$key must be a non-negative integer."]);
    }
    return $value;
}

$expectedToken = getenv('INVENTORY_API_TOKEN');
$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if (!$expectedToken || !preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)
    || !hash_equals($expectedToken, $matches[1])) {
    respond(401, ['error' => 'Unauthorized.']);
}

$dsn = getenv('DB_DSN');
if (!$dsn) {
    respond(503, ['error' => 'Database configuration is unavailable.']);
}

try {
    $pdo = new PDO($dsn, getenv('DB_USER') ?: '', getenv('DB_PASSWORD') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (Throwable $e) {
    error_log('Inventory API database connection failed: ' . $e->getMessage());
    respond(503, ['error' => 'Database is unavailable.']);
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

try {
    if ($method === 'GET') {
        if (isset($_GET['id']) && ($id === false || $id === null || $id < 1)) {
            respond(400, ['error' => 'id must be a positive integer.']);
        }

        if ($id !== null && $id !== false) {
            $stmt = $pdo->prepare('SELECT id, item_name, sku, quantity, unit, reorder_level, expiry_date, created_at, updated_at FROM inventory_stock WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $stock = $stmt->fetch();
            if (!$stock) {
                respond(404, ['error' => 'Stock item not found.']);
            }
            respond(200, ['data' => $stock]);
        }

        $limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT);
        $limit = ($limit === false || $limit === null) ? 50 : max(1, min(100, $limit));
        $offset = filter_input(INPUT_GET, 'offset', FILTER_VALIDATE_INT);
        $offset = ($offset === false || $offset === null) ? 0 : max(0, $offset);
        $stmt = $pdo->prepare('SELECT id, item_name, sku, quantity, unit, reorder_level, expiry_date, created_at, updated_at FROM inventory_stock ORDER BY item_name ASC LIMIT :limit OFFSET :offset');
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        respond(200, ['data' => $stmt->fetchAll(), 'limit' => $limit, 'offset' => $offset]);
    }

    if ($method === 'POST') {
        $input = requestBody();
        $itemName = requiredString($input, 'item_name', 255);
        $sku = requiredString($input, 'sku', 100);
        $unit = requiredString($input, 'unit', 50);
        $quantity = nonNegativeInt($input, 'quantity');
        $reorderLevel = array_key_exists('reorder_level', $input)
            ? nonNegativeInt($input, 'reorder_level') : 0;
        $expiryDate = $input['expiry_date'] ?? null;
        if ($expiryDate !== null && (!is_string($expiryDate)
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiryDate)
            || !checkdate((int) substr($expiryDate, 5, 2), (int) substr($expiryDate, 8, 2), (int) substr($expiryDate, 0, 4)))) {
            respond(422, ['error' => 'expiry_date must be a valid YYYY-MM-DD date or null.']);
        }

        $stmt = $pdo->prepare('INSERT INTO inventory_stock (item_name, sku, quantity, unit, reorder_level, expiry_date) VALUES (:item_name, :sku, :quantity, :unit, :reorder_level, :expiry_date)');
        try {
            $stmt->execute([
                'item_name' => $itemName,
                'sku' => $sku,
                'quantity' => $quantity,
                'unit' => $unit,
                'reorder_level' => $reorderLevel,
                'expiry_date' => $expiryDate,
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                respond(409, ['error' => 'An inventory item with this SKU already exists.']);
            }
            throw $e;
        }

        $newId = (int) $pdo->lastInsertId();
        respond(201, ['data' => ['id' => $newId, 'item_name' => $itemName, 'sku' => $sku, 'quantity' => $quantity, 'unit' => $unit, 'reorder_level' => $reorderLevel, 'expiry_date' => $expiryDate]]);
    }

    if ($method === 'PATCH') {
        if ($id === false || $id === null || $id < 1) {
            respond(400, ['error' => 'A positive id query parameter is required.']);
        }
        $input = requestBody();
        $allowed = ['item_name', 'sku', 'quantity', 'unit', 'reorder_level', 'expiry_date'];
        $updates = array_intersect_key($input, array_flip($allowed));
        if (!$updates || count($updates) !== count($input)) {
            respond(422, ['error' => 'Provide one or more valid stock fields to update.']);
        }

        $values = [];
        foreach ($updates as $key => $value) {
            if ($key === 'item_name') $value = requiredString([$key => $value], $key, 255);
            if ($key === 'sku') $value = requiredString([$key => $value], $key, 100);
            if ($key === 'unit') $value = requiredString([$key => $value], $key, 50);
            if ($key === 'quantity' || $key === 'reorder_level') $value = nonNegativeInt([$key => $value], $key);
            if ($key === 'expiry_date' && $value !== null && (!is_string($value)
                || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)
                || !checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)))) {
                respond(422, ['error' => 'expiry_date must be a valid YYYY-MM-DD date or null.']);
            }
            $values[$key] = $value;
        }

        $set = [];
        foreach ($values as $key => $value) {
            $set[] = "$key = :$key";
        }
        $values['id'] = $id;
        $stmt = $pdo->prepare('UPDATE inventory_stock SET ' . implode(', ', $set) . ' WHERE id = :id');
        try {
            $stmt->execute($values);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                respond(409, ['error' => 'An inventory item with this SKU already exists.']);
            }
            throw $e;
        }
        if ($stmt->rowCount() === 0) {
            $check = $pdo->prepare('SELECT id FROM inventory_stock WHERE id = :id');
            $check->execute(['id' => $id]);
            if (!$check->fetch()) respond(404, ['error' => 'Stock item not found.']);
        }
        respond(200, ['message' => 'Stock item updated.']);
    }

    header('Allow: GET, POST, PATCH');
    respond(405, ['error' => 'Method not allowed.']);
} catch (Throwable $e) {
    error_log('Inventory API error: ' . $e->getMessage());
    respond(500, ['error' => 'An internal server error occurred.']);
}