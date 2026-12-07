<?php
declare(strict_types=1);

/**
 * Billing delete API endpoint.
 * DELETE /api/billing/delete.php?id=123
 * Soft-deletes a record; requires billing_records(id, deleted_at, deleted_by).
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $data): never
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'DELETE') {
    header('Allow: DELETE');
    respond(405, ['error' => 'Method not allowed']);
}

session_start();
$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
$role = $_SESSION['role'] ?? '';
if (!$userId || !in_array($role, ['admin', 'billing_manager'], true)) {
    respond(403, ['error' => 'Forbidden']);
}

$providedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
$sessionToken = $_SESSION['csrf_token'] ?? '';
if (!is_string($providedToken) || !is_string($sessionToken) || $sessionToken === '' || !hash_equals($sessionToken, $providedToken)) {
    respond(403, ['error' => 'Invalid CSRF token']);
}

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) {
    respond(400, ['error' => 'A valid billing record id is required']);
}

try {
    $dsn = getenv('PDO_DSN');
    $dbUser = getenv('PDO_USER');
    $dbPassword = getenv('PDO_PASSWORD');
    if (!$dsn || $dbUser === false || $dbPassword === false) {
        throw new RuntimeException('Database configuration is missing');
    }

    $pdo = new PDO($dsn, $dbUser, $dbPassword, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->beginTransaction();
    $query = $pdo->prepare(
        'UPDATE billing_records
         SET deleted_at = CURRENT_TIMESTAMP, deleted_by = :user_id
         WHERE id = :id AND deleted_at IS NULL'
    );
    $query->execute(['user_id' => $userId, 'id' => $id]);

    if ($query->rowCount() !== 1) {
        $pdo->rollBack();
        respond(404, ['error' => 'Billing record not found']);
    }
    $pdo->commit();
    respond(200, ['message' => 'Billing record deleted']);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Billing delete failed: ' . $exception->getMessage());
    respond(500, ['error' => 'Unable to delete billing record']);
}