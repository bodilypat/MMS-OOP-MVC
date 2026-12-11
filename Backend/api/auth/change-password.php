<!-- 
  * OOP-MVC Medical Management System
  * Staff change-password API endpoint.
  * File: Backend/api/auth/change-password.php
  * Method: POST
  * Required fields: current_password, new_password, confirm_password
  -->
<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../helpers/auth_api.php';

if (!function_exists('authVerifyCsrf')) {
    function authVerifyCsrf(): void
    {
        $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';

        if (!is_string($provided) || $provided === '') {
            authJson(403, [
                'success' => false,
                'message' => 'Invalid CSRF token.',
            ]);
        }

        $expected = $_SESSION['csrf_token'] ?? '';

        if (!is_string($expected) || $expected === '' || !hash_equals($expected, $provided)) {
            authJson(403, [
                'success' => false,
                'message' => 'Invalid CSRF token.',
            ]);
        }
    }
}

authMethod('POST');

if (!function_exists('authRequireUser') || !function_exists('authVerifyCsrf')) {
    authJson(500, [
        'success' => false,
        'message' => 'Authentication service is unavailable.',
    ]);
}

$user = authRequireUser();
$authUserId = filter_var($user['id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);

if ($authUserId === false) {
    authJson(401, [
        'success' => false,
        'message' => 'Authentication required.',
    ]);
}

if (!function_exists('authVerifyCsrf')) {
    authJson(500, [
        'success' => false,
        'message' => 'Authentication service is unavailable.',
    ]);
}

authVerifyCsrf();

$data = authInput();
$current = $data['current_password'] ?? '';
$newPassword = $data['new_password'] ?? '';
$confirm = $data['confirm_password'] ?? '';

if (
    !is_string($current) || $current === '' || strlen($current) > 1024 ||
    !is_string($newPassword) || strlen($newPassword) < 15 || strlen($newPassword) > 1024 ||
    !is_string($confirm) || !hash_equals($newPassword, $confirm)
) {
    authJson(422, [
        'success' => false,
        'message' => 'Invalid password details. Use at least 15 characters and ensure both new passwords match.',
    ]);
}

$pdo = null;

try {
    $pdo = authDb();
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        'SELECT password_hash FROM users WHERE id = :id FOR UPDATE'
    );
    $stmt->execute([':id' => $authUserId]);
    $record = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$record || !is_string($record['password_hash']) ||
        !password_verify($current, $record['password_hash'])) {
        $pdo->rollBack();

        authJson(422, [
            'success' => false,
            'message' => 'Current password is incorrect.',
        ]);
    }

    if (password_verify($newPassword, $record['password_hash'])) {
        $pdo->rollBack();

        authJson(422, [
            'success' => false,
            'message' => 'Choose a password different from the current password.',
        ]);
    }

    $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
    if ($passwordHash === false) {
        throw new RuntimeException('Password hashing failed.');
    }

    $update = $pdo->prepare(
        'UPDATE users
         SET password_hash = :hash, updated_at = CURRENT_TIMESTAMP
         WHERE id = :id'
    );
    $update->execute([
        ':hash' => $passwordHash,
        ':id' => $authUserId,
    ]);

    if ($update->rowCount() !== 1) {
        throw new RuntimeException('Password update affected an unexpected number of rows.');
    }

    $pdo->commit();

    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Session rotation failed.');
    }

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    authJson(200, [
        'success' => true,
        'message' => 'Password changed successfully.',
        'data' => [
            'csrf_token' => $_SESSION['csrf_token'],
        ],
    ]);
} catch (PDOException $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Password change database error: ' . $e->getMessage());

    authJson(500, [
        'success' => false,
        'message' => 'Unable to change password at this time.',
    ]);
} catch (Throwable $e) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Password change error: ' . $e->getMessage());

    authJson(500, [
        'success' => false,
        'message' => 'Unable to change password at this time.',
    ]);
}
