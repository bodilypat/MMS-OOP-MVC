<?php

declare(strict_types=1);

/** Patient invoice and billing operations. Monetary values use integer cents. */
final class Invoice
{
	public const DRAFT = 'draft';
	public const ISSUED = 'issued';
	public const PARTIALLY_PAID = 'partially_paid';
	public const PAID = 'paid';
	public const OVERDUE = 'overdue';
	public const VOID = 'void';

	private array $items = [];
	private array $payments = [];
	private string $status = self::DRAFT;

	public function __construct(
		private string $invoiceNumber,
		private int $patientId,
		private string $currency = 'USD',
		private ?string $dueDate = null
	) {
		if (trim($invoiceNumber) === '' || $patientId <= 0) {
			throw new InvalidArgumentException('Invoice number and valid patient ID are required.');
		}
		$this->currency = strtoupper($currency);
	}

	public function addItem(string $description, int $quantity, int $unitPriceCents): void
	{
		$this->assertDraft();
		if (trim($description) === '' || $quantity <= 0 || $unitPriceCents < 0) {
			throw new InvalidArgumentException('Invalid invoice item.');
		}

		$this->items[] = [
			'description' => trim($description),
			'quantity' => $quantity,
			'unit_price_cents' => $unitPriceCents,
			'total_cents' => $quantity * $unitPriceCents,
		];
	}

	public function issue(): void
	{
		$this->assertDraft();
		if ($this->items === []) {
			throw new LogicException('An invoice must contain at least one item.');
		}
		$this->status = self::ISSUED;
	}

	public function recordPayment(int $amountCents, string $method, ?string $reference = null): void
	{
		if (!in_array($this->status, [self::ISSUED, self::PARTIALLY_PAID, self::OVERDUE], true)) {
			throw new LogicException('Invoice is not open for payment.');
		}
		if ($amountCents <= 0 || $amountCents > $this->balanceDueCents() || trim($method) === '') {
			throw new InvalidArgumentException('Payment amount or method is invalid.');
		}

		$this->payments[] = [
			'amount_cents' => $amountCents,
			'method' => trim($method),
			'reference' => $reference,
			'paid_at' => date(DATE_ATOM),
		];
		$this->status = $this->balanceDueCents() === 0 ? self::PAID : self::PARTIALLY_PAID;
	}

	public function markOverdue(?string $today = null): void
	{
		if ($this->dueDate !== null && $this->dueDate < ($today ?? date('Y-m-d'))
			&& in_array($this->status, [self::ISSUED, self::PARTIALLY_PAID], true)) {
			$this->status = self::OVERDUE;
		}
	}

	public function void(): void
	{
		if ($this->payments !== [] || $this->status === self::PAID) {
			throw new LogicException('An invoice with payments cannot be voided.');
		}
		$this->status = self::VOID;
	}

	public function subtotalCents(): int
	{
		return array_sum(array_column($this->items, 'total_cents'));
	}

	public function amountPaidCents(): int
	{
		return array_sum(array_column($this->payments, 'amount_cents'));
	}

	public function balanceDueCents(): int
	{
		return max(0, $this->subtotalCents() - $this->amountPaidCents());
	}

	public function toArray(): array
	{
		return [
			'invoice_number' => $this->invoiceNumber,
			'patient_id' => $this->patientId,
			'currency' => $this->currency,
			'due_date' => $this->dueDate,
			'status' => $this->status,
			'items' => $this->items,
			'subtotal_cents' => $this->subtotalCents(),
			'payments' => $this->payments,
			'amount_paid_cents' => $this->amountPaidCents(),
			'balance_due_cents' => $this->balanceDueCents(),
		];
	}

	private function assertDraft(): void
	{
		if ($this->status !== self::DRAFT) {
			throw new LogicException('Only draft invoices can be edited.');
		}
	}
}
