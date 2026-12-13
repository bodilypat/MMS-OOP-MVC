<?php
declare(strict_types=1);

/**
 * OOP MVC Medical Management System
 * Business Logic for Billing Services
 * services/BillingService.php
 */
namespace App\Backend\Services;

use DateTimeImmutable;
use InvalidArgumentException;
use PDO;
use RuntimeException;

final class BillingService
{
    public const DEFAULT_DUE_DAYS = 30;

    public function __construct(private readonly PDO $db)
    {
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    /**
     * Calculates invoice totals from line items.
     * Supported item keys: description (or name/service_name), quantity,
     * unit_price (or price/service_rate), discount_percent, tax_percent.
     */
    public function calculateInvoice(array $items, array $rules = []): array
    {
        if ($items === []) {
            throw new InvalidArgumentException('Invoice must contain at least one billable item.');
        }

        $calculatedItems = [];
        $subtotal = 0.0;
        $itemDiscount = 0.0;
        $tax = 0.0;

        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                throw new InvalidArgumentException("Invoice item {$index} is invalid.");
            }

            $description = $item['description']
                ?? $item['name']
                ?? $item['service_name']
                ?? 'Medical service';
            $quantity = (float) ($item['quantity'] ?? 1);
            $unitPrice = (float) ($item['unit_price'] ?? $item['price'] ?? $item['service_rate'] ?? 0);
            $discountPercent = (float) ($item['discount_percent'] ?? 0);
            $taxPercent = (float) ($item['tax_percent'] ?? $rules['tax_percent'] ?? 0);

            if ($description === '' || $quantity <= 0 || $unitPrice < 0) {
                throw new InvalidArgumentException("Invoice item {$index} has invalid values.");
            }
            if ($discountPercent < 0 || $discountPercent > 100 || $taxPercent < 0 || $taxPercent > 100) {
                throw new InvalidArgumentException("Invoice item {$index} has an invalid discount or tax rate.");
            }

            $lineSubtotal = $this->money($quantity * $unitPrice);
            $lineDiscount = $this->money($lineSubtotal * $discountPercent / 100);
            $lineTaxable = $this->money($lineSubtotal - $lineDiscount);
            $lineTax = $this->money($lineTaxable * $taxPercent / 100);

            $subtotal += $lineSubtotal;
            $itemDiscount += $lineDiscount;
            $tax += $lineTax;
            $calculatedItems[] = [
                'description' => (string) $description,
                'quantity' => $quantity,
                'unit_price' => $this->money($unitPrice),
                'subtotal' => $lineSubtotal,
                'discount' => $lineDiscount,
                'tax' => $lineTax,
                'total' => $this->money($lineTaxable + $lineTax),
            ];
        }

        $invoiceDiscountPercent = (float) ($rules['invoice_discount_percent'] ?? 0);
        if ($invoiceDiscountPercent < 0 || $invoiceDiscountPercent > 100) {
            throw new InvalidArgumentException('Invoice discount percentage must be between 0 and 100.');
        }

        $invoiceDiscount = $this->money(($subtotal - $itemDiscount) * $invoiceDiscountPercent / 100);
        $discount = $this->money($itemDiscount + $invoiceDiscount);
        $totalBeforeTax = $this->money($subtotal - $discount);

        // If an invoice-level discount is used, tax must be recalculated on discounted taxable items.
        // The item-level tax calculation remains final for item-level discounts.
        if ($invoiceDiscount > 0 && $tax > 0) {
            $netFactor = $totalBeforeTax / max(0.01, $subtotal - $itemDiscount);
            $tax = $this->money($tax * $netFactor);
        }

        $total = $this->money($totalBeforeTax + $tax);

        return [
            'items' => $calculatedItems,
            'subtotal' => $this->money($subtotal),
            'discount' => $discount,
            'tax' => $this->money($tax),
            'total' => $total,
        ];
    }

    public function generateInvoiceNumber(?\DateTimeInterface $date = null): string
    {
        $date ??= new DateTimeImmutable();
        $random = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        return 'INV-' . $date->format('Ymd') . '-' . $random;
    }

    public function createInvoice(int $patientId, array $items, array $options = []): array
    {
        if ($patientId <= 0) {
            throw new InvalidArgumentException('A valid patient ID is required.');
        }

        $calculation = $this->calculateInvoice($items, $options);
        $invoiceNumber = $this->generateInvoiceNumber();
        $dueDays = (int) ($options['due_days'] ?? self::DEFAULT_DUE_DAYS);
        if ($dueDays < 0) {
            throw new InvalidArgumentException('Due days cannot be negative.');
        }

        $now = new DateTimeImmutable();
        $dueDate = $now->modify("+{$dueDays} days")->format('Y-m-d');
        $this->db->beginTransaction();

        try {
            $statement = $this->db->prepare(
                'INSERT INTO invoices (invoice_number, patient_id, issue_date, due_date, subtotal, discount_amount, tax_amount, total_amount, status) '
                . 'VALUES (:invoice_number, :patient_id, :issue_date, :due_date, :subtotal, :discount, :tax, :total, :status)'
            );
            $statement->execute([
                'invoice_number' => $invoiceNumber,
                'patient_id' => $patientId,
                'issue_date' => $now->format('Y-m-d'),
                'due_date' => $dueDate,
                'subtotal' => $calculation['subtotal'],
                'discount' => $calculation['discount'],
                'tax' => $calculation['tax'],
                'total' => $calculation['total'],
                'status' => 'unpaid',
            ]);

            $invoiceId = (int) $this->db->lastInsertId();
            if ($invoiceId <= 0) {
                throw new RuntimeException('Could not determine the generated invoice ID.');
            }

            $itemStatement = $this->db->prepare(
                'INSERT INTO invoice_items (invoice_id, description, quantity, unit_price, discount_amount, tax_amount, line_total) '
                . 'VALUES (:invoice_id, :description, :quantity, :unit_price, :discount, :tax, :line_total)' 
            );
            foreach ($calculation['items'] as $item) {
                $itemStatement->execute([
                    'invoice_id' => $invoiceId,
                    'description' => $item['description'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'discount' => $item['discount'],
                    'tax' => $item['tax'],
                    'line_total' => $item['total'],
                ]);
            }

            $this->db->commit();
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }

        return [
            'invoice_id' => $invoiceId,
            'invoice_number' => $invoiceNumber,
            'issue_date' => $now->format('Y-m-d'),
            'due_date' => $dueDate,
            'status' => 'unpaid',
            'patient_id' => $patientId,
        ] + $calculation;
    }

    public function applyPayment(int $invoiceId, float $amount): array
    {
        if ($invoiceId <= 0) {
            throw new InvalidArgumentException('A valid invoice ID is required.');
        }
        if ($amount <= 0) {
            throw new InvalidArgumentException('Payment amount must be greater than zero.');
        }

        $statement = $this->db->prepare(
            'SELECT id, total_amount, status FROM invoices WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $invoiceId]);
        $invoice = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$invoice) {
            throw new RuntimeException('Invoice not found.');
        }

        $total = (float) $invoice['total_amount'];
        $payment = $this->money($amount);
        if ($payment > $total) {
            throw new InvalidArgumentException('Payment cannot exceed the invoice total.');
        }

        $paid = $this->money($payment);
        $status = $paid === $total ? 'paid' : 'partial';
        $update = $this->db->prepare(
            'UPDATE invoices SET status = :status, amount_paid = :amount_paid WHERE id = :id'
        );
        $update->execute([
            'status' => $status,
            'amount_paid' => $paid,
            'id' => $invoiceId,
        ]);

        return [
            'invoice_id' => $invoiceId,
            'paid_amount' => $paid,
            'balance' => $this->money($total - $paid),
            'status' => $status,
        ];
    }

    private function money(float $amount): float
    {
        return round($amount, 2);
    }
}



