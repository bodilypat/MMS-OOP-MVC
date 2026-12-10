<!-- 
  OOP-MVC Medical Management System
  Backend/api/appointments/cancel.php
  Handles API requests to cancel an existing appointment.
-->
  
<?php
declare(strict_types=1);

/**
 * POST /api/appointments/cancel.php
 *
 * Expects a JSON body: {"appointment_id": 123}
 * Requires an authenticated session and matching X-CSRF-Token header.
 * Database environment variables: DB_DSN, DB_USER, DB_PASSWORD.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    respond(405, ['error' => 'Method not allowed']);
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$patientId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
if ($patientId === false) {
    respond(401, ['error' => 'Authentication required']);
}

$csrfToken = $_SESSION['csrf_token'] ?? '';
$requestToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($csrfToken) || $csrfToken === '' ||
    !is_string($requestToken) || !hash_equals($csrfToken, $requestToken)) {
    respond(403, ['error' => 'Invalid CSRF token']);
}

$contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '', 2)[0]));
if ($contentType !== 'application/json') {
    respond(415, ['error' => 'Content-Type must be application/json']);
}

$rawBody = file_get_contents('php://input');
if ($rawBody === false || trim($rawBody) === '') {
    respond(400, ['error' => 'Invalid JSON body']);
}

$payload = json_decode($rawBody, true);
if (!is_array($payload) || json_last_error() !== JSON_ERROR_NONE) {
    respond(400, ['error' => 'Invalid JSON body']);
}

$appointmentId = filter_var($payload['appointment_id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
if ($appointmentId === false) {
    respond(400, ['error' => 'A valid appointment_id is required']);
}

$pdo = null;

try {
    $dsn = getenv('DB_DSN');
    if (!$dsn) {
        throw new RuntimeException('Database configuration is missing');
    }

    $pdo = new PDO($dsn, getenv('DB_USER') ?: '', getenv('DB_PASSWORD') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $pdo->beginTransaction();

    $query = $pdo->prepare(
        'SELECT id, status, scheduled_at
         FROM appointments
         WHERE id = :appointment_id AND patient_id = :patient_id
         FOR UPDATE'
    );
    $query->execute([
        'appointment_id' => $appointmentId,
        'patient_id' => $patientId,
    ]);
    $appointment = $query->fetch();

    // The response deliberately does not reveal appointments owned by others.
    if (!$appointment) {
        $pdo->rollBack();
        respond(404, ['error' => 'Appointment not found']);
    }

    if (!in_array($appointment['status'], ['scheduled', 'confirmed'], true)) {
        $pdo->rollBack();
        respond(409, ['error' => 'Appointment cannot be cancelled in its current state']);
    }

    $scheduledAt = new DateTimeImmutable((string) $appointment['scheduled_at']);
    if ($scheduledAt <= new DateTimeImmutable('now')) {
        $pdo->rollBack();
        respond(409, ['error' => 'Past appointments cannot be cancelled']);
    }

    $update = $pdo->prepare(
        "UPDATE appointments
         SET status = 'cancelled', updated_at = CURRENT_TIMESTAMP
         WHERE id = :appointment_id
           AND patient_id = :patient_id
           AND status IN ('scheduled', 'confirmed')"
    );
    $update->execute([
        'appointment_id' => $appointmentId,
        'patient_id' => $patientId,
    ]);

    if ($update->rowCount() !== 1) {
        $pdo->rollBack();
        respond(409, ['error' => 'Appointment cannot be cancelled in its current state']);
    }

    $pdo->commit();

    respond(200, [
        'message' => 'Appointment cancelled',
        'appointment_id' => (int) $appointmentId,
        'status' => 'cancelled',
    ]);
} catch (Throwable $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Appointment cancellation failed: ' . $exception->getMessage());
    respond(500, ['error' => 'Unable to cancel appointment']);
}
