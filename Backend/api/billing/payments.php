<?php

declare(strict_types=1);
/**
 * OOP-MVC Medical Management System
 * Get Billing Payments API Endpoint
 * GET /Backend/api/billing/payments.php
 * Requires an authenticated session with a user role of admin, billing, or patient.
 */

header('Content-Type: application/json; charset=utf-8');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function sendJsonResponse(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    sendJsonResponse(405, [
        'success' => false,
        'message' => 'Method not allowed.',
    ]);
}

if (!isset($_SESSION['user_id']) && !isset($_SESSION['id'])) {
    sendJsonResponse(401, [
        'success' => false,
        'message' => 'Authentication required.',
    ]);
}

$role = strtolower((string) ($_SESSION['role'] ?? $_SESSION['user_role'] ?? ''));
if (!in_array($role, ['admin', 'billing', 'patient'], true)) {
    sendJsonResponse(403, [
        'success' => false,
        'message' => 'You do not have permission to view payments.',
    ]);
}

require_once dirname(__DIR__, 2) . '/config/database.php';

try {
    $databaseClass = 'Database';

    if (!class_exists($databaseClass)) {
        sendJsonResponse(500, [
            'success' => false,
            'message' => 'Database service is unavailable.',
        ]);
    }

    $database = new $databaseClass();
    $pdo = $database->getConnection();

    if ($role === 'patient') {
        $patientId = $_SESSION['patient_id']
            ?? $_SESSION['patientId']
            ?? $_SESSION['user_id']
            ?? $_SESSION['id']
            ?? null;

        if ($patientId === null) {
            sendJsonResponse(400, [
                'success' => false,
                'message' => 'Patient account is missing a patient identifier.',
            ]);
        }

        $statement = $pdo->prepare(
            'SELECT * FROM payments WHERE patient_id = :patient_id ORDER BY created_at DESC, id DESC'
        );
        $statement->execute(['patient_id' => $patientId]);
    } else {
        $statement = $pdo->query(
            'SELECT * FROM payments ORDER BY created_at DESC, id DESC'
        );
    }

    $payments = $statement->fetchAll(PDO::FETCH_ASSOC);

    sendJsonResponse(200, [
        'success' => true,
        'payments' => $payments,
    ]);
} catch (Throwable $exception) {
    error_log('Failed to retrieve payments: ' . $exception->getMessage());
    sendJsonResponse(500, [
        'success' => false,
        'message' => 'Failed to retrieve payments.',
    ]);
}







