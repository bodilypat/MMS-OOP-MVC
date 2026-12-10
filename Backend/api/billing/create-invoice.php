<!-- 
  OOP-MVC Medical Management System
  Create Invoice API Endpoint
  POST /Backend/api/billing/create-invoice.php
  Requires an authenticated session with a user role of admin or billing.
-->
  
<?php
declare(strict_types=1);

/**
 * POST /Backend/api/billing/create-invoice.php
 * Creates an unpaid invoice and validates all monetary values in cents.
 * Expected tables: patients(id), invoices(...), invoice_items(...).
 */
header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function centsToAmount(int $cents): string
{
    $whole = intdiv($cents, 100);
    $fraction = $cents % 100;
    return $whole . '.' . str_pad((string)$fraction, 2, '0', STR_PAD_LEFT);
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    respond(405, ['error' => 'Method not allowed']);
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$role = $_SESSION['role'] ?? '';
if (!$userId) {
    respond(401, ['error' => 'Authentication required']);
}
if (!in_array($role, ['admin', 'billing'], true)) {
    respond(403, ['error' => 'Insufficient permissions']);
}

$contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
if ($contentType !== 'application/json') {
    respond(415, ['error' => 'Content-Type must be application/json']);
}

$json = file_get_contents('php://input');
$body = json_decode($json === false ? '' : $json, true);
if (!is_array($body) || json_last_error() !== JSON_ERROR_NONE) {
    respond(400, ['error' => 'Invalid JSON body']);
}

$patientId = filter_var($body['patient_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$currency = strtoupper(trim((string)($body['currency'] ?? 'USD')));
$dueDate = $body['due_date'] ?? null;
$items = $body['items'] ?? null;

if (!$patientId || !preg_match('/^[A-Z]{3}$/', $currency) || !is_array($items) || count($items) < 1 || count($items) > 100) {
    respond(422, ['error' => 'Provide a valid patient_id, currency, and 1–100 items']);
}
if ($dueDate !== null) {
    if (!is_string($dueDate)) {
        respond(422, ['error' => 'due_date must use YYYY-MM-DD']);
    }
    $date = DateTime::createFromFormat('!Y-m-d', $dueDate);
    $errors = DateTime::getLastErrors();
    if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format('Y-m-d') !== $dueDate) {
        respond(422, ['error' => 'due_date must use YYYY-MM-DD']);
    }
}

// Derive all monetary values from integer cents; client-supplied totals are ignored.
$normalizedItems = [];
$subtotalCents = 0;
foreach ($items as $item) {
    if (!is_array($item)) {
        respond(422, ['error' => 'Each item must be an object']);
    }

    $description = trim((string)($item['description'] ?? ''));
    $quantity = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]);
    $price = $item['unit_price'] ?? null;

    if ($description === '' || strlen($description) > 255 || !$quantity ||
        (!is_string($price) && !is_int($price) && !is_float($price)) ||
        !preg_match('/^(?:0|[1-9]\d{0,7})(?:\.\d{1,2})?$/', (string)$price)) {
        respond(422, ['error' => 'Invalid item description, quantity, or unit_price']);
    }

    [$whole, $fraction] = array_pad(explode('.', (string)$price, 2), 2, '0');
    $unitCents = ((int)$whole * 100) + (int)str_pad($fraction, 2, '0', STR_PAD_RIGHT);

    if ($unitCents < 1 || $unitCents > intdiv(PHP_INT_MAX, $quantity)) {
        respond(422, ['error' => 'Item amount is out of range']);
    }

    $lineCents = $unitCents * $quantity;
    if ($subtotalCents > PHP_INT_MAX - $lineCents) {
        respond(422, ['error' => 'Invoice total is out of range']);
    }

    $subtotalCents += $lineCents;
    $normalizedItems[] = [$description, $quantity, $unitCents, $lineCents];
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

    $pdo->beginTransaction();

    $patient = $pdo->prepare('SELECT id FROM patients WHERE id = :id');
    $patient->execute(['id' => $patientId]);
    if (!$patient->fetchColumn()) {
        $pdo->rollBack();
        respond(404, ['error' => 'Patient not found']);
    }

    $amount = centsToAmount($subtotalCents);
    $createInvoice = $pdo->prepare(
        "INSERT INTO invoices (patient_id, created_by, subtotal, total, currency, due_date, status, created_at)
         VALUES (:patient_id, :created_by, :subtotal, :total, :currency, :due_date, 'unpaid', CURRENT_TIMESTAMP)"
    );
    $createInvoice->execute([
        'patient_id' => $patientId,
        'created_by' => $userId,
        'subtotal' => $amount,
        'total' => $amount,
        'currency' => $currency,
        'due_date' => $dueDate,
    ]);

    $invoiceId = (int)$pdo->lastInsertId();
    if ($invoiceId < 1) {
        throw new RuntimeException('Database did not return an invoice ID');
    }

    $createItem = $pdo->prepare(
        'INSERT INTO invoice_items (invoice_id, description, quantity, unit_price, line_total)
         VALUES (:invoice_id, :description, :quantity, :unit_price, :line_total)'
    );
    foreach ($normalizedItems as [$description, $quantity, $unitCents, $lineCents]) {
        $createItem->execute([
            'invoice_id' => $invoiceId,
            'description' => $description,
            'quantity' => $quantity,
            'unit_price' => centsToAmount($unitCents),
            'line_total' => centsToAmount($lineCents),
        ]);
    }

    $pdo->commit();
    respond(201, [
        'id' => $invoiceId,
        'patient_id' => $patientId,
        'subtotal' => $amount,
        'total' => $amount,
        'currency' => $currency,
        'due_date' => $dueDate,
        'status' => 'unpaid',
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Billing invoice creation failed: ' . $e->getMessage());
    respond(500, ['error' => 'Unable to create invoice']);
}
