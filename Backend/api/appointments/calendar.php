<!-- 
  OOP-MVC Medical Management System
  Backend/api/appointments/calendar.php
  Handles API requests to fetch the appointment calendar for a patient.
-->
<?php
declare(strict_types=1);

/**
 * GET /api/appointments/calendar.php
 *
 * Requires an authenticated session.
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
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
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

    $query = $pdo->prepare(
        'SELECT id, status, scheduled_at
         FROM appointments
         WHERE patient_id = :patient_id
         ORDER BY scheduled_at ASC'
    );
    $query->execute(['patient_id' => $patientId]);
    $appointments = $query->fetchAll();

    respond(200, ['appointments' => $appointments]);
} catch (Throwable $e) {
    respond(500, ['error' => 'An unexpected error occurred']);
}

