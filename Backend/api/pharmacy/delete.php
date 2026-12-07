<?php
declare(strict_types=1);

// DELETE /Backend/api/pharmacy/delete.php?id=123
header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'DELETE') {
    header('Allow: DELETE');
    respond(405, ['success' => false, 'message' => 'Method not allowed.']);
}

session_start();
if (empty($_SESSION['user_id'])) {
    respond(401, ['success' => false, 'message' => 'Authentication required.']);
}

$role = strtolower((string) ($_SESSION['role'] ?? ''));
if (!in_array($role, ['admin', 'administrator', 'pharmacist'], true)) {
    respond(403, ['success' => false, 'message' => 'Insufficient permissions.']);
}

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id < 1) {
    respond(400, ['success' => false, 'message' => 'A valid pharmacy item id is required.']);
}

try {
    require_once __DIR__ . '/../../config/database.php';
    if (!isset($pdo) || !$pdo instanceof PDO) {
        throw new RuntimeException('Database connection unavailable.');
    }

    $statement = $pdo->prepare('DELETE FROM pharmacy WHERE id = :id');
    $statement->execute(['id' => $id]);
    if ($statement->rowCount() === 0) {
        respond(404, ['success' => false, 'message' => 'Pharmacy item not found.']);
    }

    respond(200, ['success' => true, 'message' => 'Pharmacy item deleted.']);
} catch (Throwable $exception) {
    error_log('Pharmacy delete failed: ' . $exception->getMessage());
    respond(500, ['success' => false, 'message' => 'Unable to delete pharmacy item.']);
}