<?php
declare(strict_types=1);

/**
 * Billing invoice update API.
 * Configure bootstrap.php to provide an authenticated $currentUser and PDO $pdo.
 * Expected invoice columns: id, amount_cents, due_date, status, notes, updated_at.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['PATCH', 'PUT'], true)) {
    header('Allow: PATCH, PUT');
    respond(405, ['error' => 'Method not allowed']);
}

require_once dirname(__DIR__, 3) . '/bootstrap.php';

if (!isset($pdo, $currentUser) || !$pdo instanceof PDO || !is_array($currentUser)) {
    error_log('Billing API bootstrap must provide PDO $pdo and authenticated $currentUser.');
    respond(500, ['error' => 'Service configuration error']);
}
if (!in_array($currentUser['role'] ?? '', ['billing', 'admin'], true)) {
    respond(403, ['error' => 'Forbidden']);
}

$invoiceId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($invoiceId === false || $invoiceId === null) {
    respond(400, ['error' => 'A valid invoice id is required']);
}

$body = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($body) || json_last_error() !== JSON_ERROR_NONE) {
    respond(400, ['error' => 'Request body must be a JSON object']);
}

$allowed = ['amount_cents', 'due_date', 'status', 'notes'];
if (array_diff(array_keys($body), $allowed)) {
    respond(400, ['error' => 'Unsupported field']);
}
if ($body === []) {
    respond(400, ['error' => 'At least one field is required']);
}

$fields = [];
if (array_key_exists('amount_cents', $body)) {
    if (!is_int($body['amount_cents']) || $body['amount_cents'] < 0 || $body['amount_cents'] > 1000000000) {
        respond(422, ['error' => 'amount_cents must be an integer from 0 to 1000000000']);
    }
    $fields['amount_cents'] = $body['amount_cents'];
}
if (array_key_exists('due_date', $body)) {
    $date = is_string($body['due_date']) ? DateTimeImmutable::createFromFormat('!Y-m-d', $body['due_date']) : false;
    if (!$date || $date->format('Y-m-d') !== $body['due_date']) {
        respond(422, ['error' => 'due_date must be a valid YYYY-MM-DD date']);
    }
    $fields['due_date'] = $body['due_date'];
}
if (array_key_exists('status', $body)) {
    if (!is_string($body['status']) || !in_array($body['status'], ['draft', 'issued', 'overdue', 'void'], true)) {
        respond(422, ['error' => 'Invalid invoice status']);
    }
    $fields['status'] = $body['status'];
}
if (array_key_exists('notes', $body)) {
    if ($body['notes'] !== null && (!is_string($body['notes']) || strlen($body['notes']) > 4000)) {
        respond(422, ['error' => 'notes must be at most 4000 bytes or null']);
    }
    $fields['notes'] = $body['notes'];
}
if ($fields === []) {
    respond(400, ['error' => 'No valid fields to update']);
}

try {
    $pdo->beginTransaction();
    $check = $pdo->prepare('SELECT id FROM invoices WHERE id = :id FOR UPDATE');
    $check->execute(['id' => $invoiceId]);
    if (!$check->fetch(PDO::FETCH_ASSOC)) {
        $pdo->rollBack();
        respond(404, ['error' => 'Invoice not found']);
    }

    $assignments = [];
    $params = ['id' => $invoiceId];
    foreach ($fields as $column => $value) {
        $assignments[] = $column . ' = :' . $column;
        $params[$column] = $value;
    }
    $assignments[] = 'updated_at = CURRENT_TIMESTAMP';
    $update = $pdo->prepare('UPDATE invoices SET ' . implode(', ', $assignments) . ' WHERE id = :id');
    $update->execute($params);
    $pdo->commit();

    respond(200, ['data' => ['id' => (int) $invoiceId, 'updated' => array_keys($fields)]]);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Billing invoice update failed: ' . $exception->getMessage());
    respond(500, ['error' => 'Unable to update invoice']);
}