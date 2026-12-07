<?php
declare(strict_types=1);

use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

/**
 * POST /api/billing/payment.php
 * Requires stripe/stripe-php and invoices/payments tables (see column usage below).
 * Accepts a Stripe PaymentMethod ID; never accept or store raw card details here.
 */

$autoloadPaths = [
	__DIR__ . '/../../vendor/autoload.php',
	__DIR__ . '/../../../vendor/autoload.php',
];
foreach ($autoloadPaths as $autoloadPath) {
	if (is_file($autoloadPath)) {
		require_once $autoloadPath;
		break;
	}
}

header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $body): never
{
	http_response_code($status);
	echo json_encode($body, JSON_UNESCAPED_SLASHES);
	exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
	header('Allow: POST');
	respond(405, ['error' => 'method_not_allowed']);
}

$apiToken = getenv('BILLING_API_TOKEN') ?: '';
$stripeKey = getenv('STRIPE_SECRET_KEY') ?: '';
if ($apiToken === '' || $stripeKey === '') {
	respond(500, ['error' => 'billing_not_configured']);
}

$authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if (!preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)
	|| !hash_equals($apiToken, $matches[1])) {
	respond(401, ['error' => 'unauthorized']);
}

$request = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($request)) {
	respond(400, ['error' => 'invalid_json']);
}

$invoiceId = filter_var($request['invoice_id'] ?? null, FILTER_VALIDATE_INT);
$paymentMethodId = $request['payment_method_id'] ?? null;
$idempotencyKey = $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '';
if (!$invoiceId || $invoiceId < 1
	|| !is_string($paymentMethodId)
	|| !preg_match('/^pm_[A-Za-z0-9]+$/', $paymentMethodId)
	|| !is_string($idempotencyKey)
	|| !preg_match('/^[A-Za-z0-9_-]{16,128}$/', $idempotencyKey)) {
	respond(400, ['error' => 'invalid_request']);
}

try {
	$dsn = getenv('DATABASE_DSN') ?: '';
	$db = new PDO($dsn, getenv('DATABASE_USER') ?: '', getenv('DATABASE_PASSWORD') ?: '', [
		PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
		PDO::ATTR_EMULATE_PREPARES => false,
	]);

	$stripeClientClass = StripeClient::class;
	if (!class_exists($stripeClientClass)) {
		respond(500, ['error' => 'billing_not_configured']);
	}
	$stripe = new $stripeClientClass($stripeKey);

	$db->beginTransaction();
	// Expected columns: invoices(id, amount_due, amount_paid, currency, status).
	$query = $db->prepare('SELECT id, amount_due, amount_paid, currency, status FROM invoices WHERE id = ? FOR UPDATE');
	$query->execute([$invoiceId]);
	$invoice = $query->fetch(PDO::FETCH_ASSOC);
	if (!$invoice) {
		$db->rollBack();
		respond(404, ['error' => 'invoice_not_found']);
	}

	// Expected columns: payments(invoice_id, amount, currency, provider_payment_id, idempotency_key, status, created_at).
	$query = $db->prepare('SELECT provider_payment_id, status FROM payments WHERE idempotency_key = ?');
	$query->execute([$idempotencyKey]);
	$priorPayment = $query->fetch(PDO::FETCH_ASSOC);
	if ($priorPayment) {
		$db->commit();
		respond(200, [
			'payment_id' => $priorPayment['provider_payment_id'],
			'status' => $priorPayment['status'],
		]);
	}

	if ($invoice['status'] !== 'open') {
		$db->rollBack();
		respond(409, ['error' => 'invoice_not_payable']);
	}

	// Amount is derived from the invoice, never trusted from the client.
	$remaining = (int) round(((float) $invoice['amount_due'] - (float) $invoice['amount_paid']) * 100);
	$currency = strtolower((string) $invoice['currency']);
	if ($remaining < 1 || !preg_match('/^[a-z]{3}$/', $currency)) {
		$db->rollBack();
		respond(409, ['error' => 'invalid_invoice_balance']);
	}

	$intent = $stripe->paymentIntents->create([
		'amount' => $remaining,
		'currency' => $currency,
		'payment_method' => $paymentMethodId,
		'confirm' => true,
		'metadata' => ['invoice_id' => (string) $invoiceId],
	], ['idempotency_key' => $idempotencyKey]);

	$paymentStatus = $intent->status === 'succeeded' ? 'succeeded' : 'pending';
	$insert = $db->prepare('INSERT INTO payments (invoice_id, amount, currency, provider_payment_id, idempotency_key, status, created_at) VALUES (?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)');
	$insert->execute([$invoiceId, $remaining, $currency, $intent->id, $idempotencyKey, $paymentStatus]);

	if ($paymentStatus === 'succeeded') {
		$update = $db->prepare("UPDATE invoices SET amount_paid = amount_paid + ?, status = CASE WHEN amount_paid + ? >= amount_due THEN 'paid' ELSE status END WHERE id = ?");
		$update->execute([$remaining / 100, $remaining / 100, $invoiceId]);
	}
	$db->commit();

	respond($paymentStatus === 'succeeded' ? 200 : 202, [
		'payment_id' => $intent->id,
		'status' => $paymentStatus,
	]);
} catch (\Stripe\Exception\ApiErrorException $e) {
	if (isset($db) && $db->inTransaction()) {
		$db->rollBack();
	}
	respond(402, ['error' => 'payment_failed']);
} catch (Throwable $e) {
	if (isset($db) && $db->inTransaction()) {
		$db->rollBack();
	}
	error_log('Billing endpoint failure: ' . get_class($e));
	respond(500, ['error' => 'internal_error']);
}
