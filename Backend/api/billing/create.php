<?php
declare(strict_types=1);

/**
 * POST /api/billing/create.php
 * Expected tables: patients(id), invoices(id, patient_id, created_by, subtotal,
 * total, currency, due_date, status, created_at), invoice_items(invoice_id,
 * description, quantity, unit_price, line_total).
 */
header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $payload): never
{
	http_response_code($status);
	echo json_encode($payload, JSON_UNESCAPED_SLASHES);
	exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	header('Allow: POST');
	respond(405, ['error' => 'Method not allowed']);
}

session_start();
$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
$role = $_SESSION['role'] ?? '';
if (!$userId || !in_array($role, ['admin', 'billing'], true)) {
	respond(401, ['error' => 'Authentication required']);
}

$contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
if ($contentType !== 'application/json') {
	respond(415, ['error' => 'Content-Type must be application/json']);
}

$body = json_decode(file_get_contents('php://input'), true);
if (!is_array($body) || json_last_error() !== JSON_ERROR_NONE) {
	respond(400, ['error' => 'Invalid JSON body']);
}

$patientId = filter_var($body['patient_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$currency = strtoupper((string)($body['currency'] ?? 'USD'));
$dueDate = $body['due_date'] ?? null;
$items = $body['items'] ?? null;

if (!$patientId || !preg_match('/^[A-Z]{3}$/', $currency) || !is_array($items) || count($items) < 1 || count($items) > 100) {
	respond(422, ['error' => 'Provide a valid patient_id, currency, and 1–100 items']);
}
if ($dueDate !== null) {
	$date = DateTime::createFromFormat('!Y-m-d', (string)$dueDate);
	if (!$date || $date->format('Y-m-d') !== $dueDate) {
		respond(422, ['error' => 'due_date must use YYYY-MM-DD']);
	}
}

// Compute amounts in cents; never accept client-supplied totals.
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
		!is_string($price) && !is_int($price) && !is_float($price) ||
		!preg_match('/^(?:0|[1-9]\d{0,7})(?:\.\d{1,2})?$/', (string)$price)) {
		respond(422, ['error' => 'Invalid item description, quantity, or unit_price']);
	}
	[$whole, $fraction] = array_pad(explode('.', (string)$price, 2), 2, '0');
	$unitCents = ((int)$whole * 100) + (int)str_pad($fraction, 2, '0');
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
	if (!$patient->fetch()) {
		$pdo->rollBack();
		respond(404, ['error' => 'Patient not found']);
	}

	$amount = number_format($subtotalCents / 100, 2, '.', '');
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

	$createItem = $pdo->prepare(
		'INSERT INTO invoice_items (invoice_id, description, quantity, unit_price, line_total)
		 VALUES (:invoice_id, :description, :quantity, :unit_price, :line_total)'
	);
	foreach ($normalizedItems as [$description, $quantity, $unitCents, $lineCents]) {
		$createItem->execute([
			'invoice_id' => $invoiceId,
			'description' => $description,
			'quantity' => $quantity,
			'unit_price' => number_format($unitCents / 100, 2, '.', ''),
			'line_total' => number_format($lineCents / 100, 2, '.', ''),
		]);
	}
	$pdo->commit();
	respond(201, ['id' => $invoiceId, 'patient_id' => $patientId, 'subtotal' => $amount, 'total' => $amount, 'currency' => $currency, 'status' => 'unpaid']);
} catch (Throwable $e) {
	if (isset($pdo) && $pdo->inTransaction()) {
		$pdo->rollBack();
	}
	error_log('Billing invoice creation failed: ' . $e->getMessage());
	respond(500, ['error' => 'Unable to create invoice']);
}
