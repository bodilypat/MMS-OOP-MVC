<?php
declare(strict_types=1);

namespace App\Controllers;

use InvalidArgumentException;
use PDO;
use RuntimeException;

/** Billing operations. Authentication and patient authorization should be enforced by middleware. */
final class BillingController
{
	private const PAYMENT_METHODS = ['cash', 'check', 'card_terminal', 'insurance', 'other'];

	public function __construct(private readonly PDO $db)
	{
		$this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$this->db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
	}

	/** Create an invoice. Amounts are exact decimal strings, e.g. "125.00". */
	public function createInvoice(array $data, int $actorId): array
	{
		$patientId = filter_var($data['patient_id'] ?? null, FILTER_VALIDATE_INT);
		if ($patientId === false || $patientId < 1 || $actorId < 1) {
			throw new InvalidArgumentException('Valid patient and user IDs are required.');
		}
		$total = self::toCents($data['total'] ?? null);
		if ($total === 0) {
			throw new InvalidArgumentException('Invoice total must be greater than zero.');
		}
		$currency = strtoupper((string) ($data['currency'] ?? 'USD'));
		if (!in_array($currency, ['USD', 'CAD', 'GBP', 'EUR', 'AUD'], true)) {
			throw new InvalidArgumentException('Unsupported currency.');
		}
		$description = trim((string) ($data['description'] ?? ''));
		if ($description === '' || strlen($description) > 500) {
			throw new InvalidArgumentException('Description is required and limited to 500 characters.');
		}

		$stmt = $this->db->prepare(
			'INSERT INTO invoices (patient_id, status, currency, total_cents, paid_cents, description, created_by, created_at)
			 VALUES (:patient, :status, :currency, :total, 0, :description, :actor, CURRENT_TIMESTAMP)'
		);
		$stmt->execute([
			'patient' => $patientId,
			'status' => 'unpaid',
			'currency' => $currency,
			'total' => $total,
			'description' => $description,
			'actor' => $actorId,
		]);
		return $this->getInvoice((int) $this->db->lastInsertId());
	}

	public function getInvoice(int $invoiceId): array
	{
		if ($invoiceId < 1) {
			throw new InvalidArgumentException('Invalid invoice ID.');
		}
		$stmt = $this->db->prepare(
			'SELECT id, patient_id, status, currency, total_cents, paid_cents, description, created_at
			 FROM invoices WHERE id = :id'
		);
		$stmt->execute(['id' => $invoiceId]);
		$invoice = $stmt->fetch(PDO::FETCH_ASSOC);
		if ($invoice === false) {
			throw new RuntimeException('Invoice not found.');
		}
		foreach (['id', 'patient_id', 'total_cents', 'paid_cents'] as $key) {
			$invoice[$key] = (int) $invoice[$key];
		}
		$invoice['balance_cents'] = $invoice['total_cents'] - $invoice['paid_cents'];
		return $invoice;
	}

	/** Return a bounded, newest-first invoice list for an authorized patient. */
	public function listInvoices(int $patientId, int $limit = 50, int $offset = 0): array
	{
		if ($patientId < 1 || $limit < 1 || $limit > 100 || $offset < 0) {
			throw new InvalidArgumentException('Invalid pagination values.');
		}
		$stmt = $this->db->prepare(
			'SELECT id, patient_id, status, currency, total_cents, paid_cents, description, created_at
			 FROM invoices WHERE patient_id = :patient
			 ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset'
		);
		$stmt->bindValue(':patient', $patientId, PDO::PARAM_INT);
		$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
		$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
		$stmt->execute();
		return array_map(static function (array $row): array {
			foreach (['id', 'patient_id', 'total_cents', 'paid_cents'] as $key) {
				$row[$key] = (int) $row[$key];
			}
			$row['balance_cents'] = $row['total_cents'] - $row['paid_cents'];
			return $row;
		}, $stmt->fetchAll(PDO::FETCH_ASSOC));
	}

	/** Record a payment without handling card numbers, CVV, or banking credentials. */
	public function recordPayment(int $invoiceId, array $data, int $actorId): array
	{
		if ($invoiceId < 1 || $actorId < 1) {
			throw new InvalidArgumentException('Valid invoice and user IDs are required.');
		}
		$amount = self::toCents($data['amount'] ?? null);
		$method = (string) ($data['method'] ?? '');
		$reference = trim((string) ($data['reference'] ?? ''));
		if (!in_array($method, self::PAYMENT_METHODS, true) || strlen($reference) > 100) {
			throw new InvalidArgumentException('Invalid payment method or reference.');
		}

		try {
			$this->db->beginTransaction();
			$stmt = $this->db->prepare(
				'SELECT total_cents, paid_cents, status FROM invoices WHERE id = :id FOR UPDATE'
			);
			$stmt->execute(['id' => $invoiceId]);
			$invoice = $stmt->fetch(PDO::FETCH_ASSOC);
			if ($invoice === false) {
				throw new RuntimeException('Invoice not found.');
			}
			$balance = (int) $invoice['total_cents'] - (int) $invoice['paid_cents'];
			if ($invoice['status'] === 'void' || $amount > $balance) {
				throw new InvalidArgumentException('Invoice is void or payment exceeds the balance.');
			}

			$stmt = $this->db->prepare(
				'INSERT INTO payments (invoice_id, amount_cents, method, reference, recorded_by, created_at)
				 VALUES (:invoice, :amount, :method, :reference, :actor, CURRENT_TIMESTAMP)'
			);
			$stmt->execute([
				'invoice' => $invoiceId,
				'amount' => $amount,
				'method' => $method,
				'reference' => $reference !== '' ? $reference : null,
				'actor' => $actorId,
			]);

			$paid = (int) $invoice['paid_cents'] + $amount;
			$status = $paid === (int) $invoice['total_cents'] ? 'paid' : 'partial';
			$stmt = $this->db->prepare(
				'UPDATE invoices SET paid_cents = :paid, status = :status WHERE id = :id'
			);
			$stmt->execute(['paid' => $paid, 'status' => $status, 'id' => $invoiceId]);
			$paymentId = (int) $this->db->lastInsertId();
			$this->db->commit();

			return [
				'id' => $paymentId,
				'invoice_id' => $invoiceId,
				'amount_cents' => $amount,
				'method' => $method,
				'reference' => $reference !== '' ? $reference : null,
				'invoice_status' => $status,
				'balance_cents' => (int) $invoice['total_cents'] - $paid,
			];
		} catch (\Throwable $e) {
			if ($this->db->inTransaction()) {
				$this->db->rollBack();
			}
			throw $e;
		}
	}

	private static function toCents(mixed $value): int
	{
		if (!is_string($value) && !is_int($value)) {
			throw new InvalidArgumentException('Amount must be a decimal string with up to two decimals.');
		}
		$value = (string) $value;
		if (!preg_match('/\A(?:0|[1-9]\d{0,7})(?:\.\d{1,2})?\z/', $value)) {
			throw new InvalidArgumentException('Invalid amount.');
		}
		[$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
		return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
	}
}
