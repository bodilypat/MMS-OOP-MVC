<!-- 
  OOP-MVC Medical Management System
  Backend/api/doctors/update.php
  This file handles the API Endpoint request to update doctor information.
  Supports updating doctor details by ID.
-->

<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['PUT', 'PATCH'], true)) {
    header('Allow: PUT, PATCH');
    respond(405, ['error' => 'Method not allowed']);
}

// Set DOCTORS_API_TOKEN and the DB_* variables in the server environment.
$expectedToken = getenv('DOCTORS_API_TOKEN');
$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if (!$expectedToken || !preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)
    || !hash_equals($expectedToken, $matches[1])) {
    respond(401, ['error' => 'Unauthorized']);
}

$input = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($input)) {
    respond(400, ['error' => 'Request body must be valid JSON']);
}

if (json_last_error() !== JSON_ERROR_NONE) {
    respond(400, ['error' => 'Request body must be valid JSON']);
}

$id = filter_var($input['id'] ?? $_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    respond(400, ['error' => 'A valid doctor id is required']);
}

$allowedFields = ['name', 'specialty', 'email', 'phone', 'address', 'bio'];
$updates = array_intersect_key($input, array_flip($allowedFields));
if (!$updates) {
    respond(400, ['error' => 'Provide at least one field to update']);
}
if (array_key_exists('id', $input) && filter_var($input['id'], FILTER_VALIDATE_INT) !== $id) {
    respond(400, ['error' => 'Doctor id cannot be changed']);
}

foreach ($updates as $field => $value) {
    if ($value !== null && !is_string($value)) {
        respond(422, ['error' => "$field must be a string or null"]);
    }
    if (is_string($value) && strlen($value) > 2000) {
        respond(422, ['error' => "$field exceeds the maximum length"]);
    }
}
if (array_key_exists('name', $updates) && trim((string) $updates['name']) === '') {
    respond(422, ['error' => 'Name cannot be empty']);
}
if (isset($updates['email']) && $updates['email'] !== ''
    && !filter_var($updates['email'], FILTER_VALIDATE_EMAIL)) {
    respond(422, ['error' => 'A valid email address is required']);
}

try {
    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $database = getenv('DB_NAME') ?: '';
    $username = getenv('DB_USER') ?: '';
    $password = getenv('DB_PASSWORD') ?: '';
    if ($database === '') {
        throw new RuntimeException('Database configuration is missing');
    }

    $pdo = new PDO(
        "mysql:host={$host};dbname={$database};charset=utf8mb4",
        $username,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
    );

    $columns = array_keys($updates); // Keys are restricted to the allowlist above.
    $setClause = implode(', ', array_map(static fn(string $column): string => "`$column` = :$column", $columns));

    // Lock the target record so concurrent updates cannot return stale data.
    $pdo->beginTransaction();
    $exists = $pdo->prepare('SELECT id FROM doctors WHERE id = :id FOR UPDATE');
    $exists->execute(['id' => $id]);
    if (!$exists->fetchColumn()) {
        $pdo->rollBack();
        respond(404, ['error' => 'Doctor not found']);
    }

    $statement = $pdo->prepare("UPDATE doctors SET $setClause WHERE id = :id");
    $updates['id'] = $id;
    $statement->execute($updates);

    $statement = $pdo->prepare('SELECT id, name, specialty, email, phone, address, bio FROM doctors WHERE id = :id');
    $statement->execute(['id' => $id]);
    $doctor = $statement->fetch(PDO::FETCH_ASSOC);
    $pdo->commit();
    respond(200, ['doctor' => $doctor]);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Doctor update failed: ' . $exception->getMessage());
    respond(500, ['error' => 'Internal server error']);
}