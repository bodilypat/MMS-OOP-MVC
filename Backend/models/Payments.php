<?php

declare(strict_types=1);

namespace Backend\Models;

use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/** Payment transaction and refund persistence operations. Amounts are integer minor units. */
final class Payments
{
    public function __construct(private readonly PDO $db)
    {
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    }

    public function create(
        int $amount,
        string $currency,
        ?int $customerId = null,
        ?string $reference = null,
        ?string $idempotencyKey = null,
        array $metadata = []
    ): array {
        $this->assertPositiveAmount($amount);
        $currency = strtoupper($currency);
        if (!preg_match('/^[A-Z]{3}$/', $currency)) {
            throw new InvalidArgumentException('Currency must be a three-letter code.');
        }

        if ($idempotencyKey !== null) {
            $existing = $this->findPaymentByKey($idempotencyKey);
            if ($existing !== null) {
                return $existing;
            }
        }

        $statement = $this->db->prepare(
            'INSERT INTO payments
                (customer_id, reference, amount, currency, status, refunded_amount, idempotency_key, metadata, created_at, updated_at)
             VALUES
                (:customer_id, :reference, :amount, :currency, :status, 0, :idempotency_key, :metadata, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
        );
        $statement->execute([
            'customer_id' => $customerId,
            'reference' => $reference,
            'amount' => $amount,
            'currency' => $currency,
            'status' => 'pending',
            'idempotency_key' => $idempotencyKey,
            'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
        ]);

        return $this->get((int) $this->db->lastInsertId());
    }

    public function get(int $paymentId): array
    {
        $statement = $this->db->prepare('SELECT * FROM payments WHERE id = :id');
        $statement->execute(['id' => $paymentId]);
        $payment = $statement->fetch();
        if ($payment === false) {
            throw new RuntimeException('Payment not found.');
        }

        return $payment;
    }

    public function setStatus(int $paymentId, string $status): array
    {
        if (!in_array($status, ['pending', 'authorized', 'captured', 'failed', 'cancelled'], true)) {
            throw new InvalidArgumentException('Unsupported payment status.');
        }

        $statement = $this->db->prepare(
            'UPDATE payments SET status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
        );
        $statement->execute(['status' => $status, 'id' => $paymentId]);

        return $this->get($paymentId);
    }

    /** Record a full or partial refund, atomically enforcing the remaining refundable balance. */
    public function refund(
        int $paymentId,
        int $amount,
        ?string $reason = null,
        ?string $idempotencyKey = null
    ): array {
        $this->assertPositiveAmount($amount);

        try {
            $this->db->beginTransaction();

            if ($idempotencyKey !== null) {
                $lookup = $this->db->prepare(
                    'SELECT * FROM payment_refunds WHERE idempotency_key = :key'
                );
                $lookup->execute(['key' => $idempotencyKey]);
                $existing = $lookup->fetch();
                if ($existing !== false) {
                    if ((int) $existing['payment_id'] !== $paymentId || (int) $existing['amount'] !== $amount) {
                        throw new RuntimeException('Idempotency key was already used for a different refund.');
                    }
                    $this->db->commit();
                    return $existing;
                }
            }

            $update = $this->db->prepare(
                "UPDATE payments
                 SET refunded_amount = refunded_amount + :amount,
                     status = CASE WHEN refunded_amount + :new_total >= amount THEN 'refunded' ELSE 'partially_refunded' END,
                     updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id
                   AND status IN ('captured', 'partially_refunded')
                   AND refunded_amount + :limit_amount <= amount"
            );
            $update->execute([
                'amount' => $amount,
                'new_total' => $amount,
                'id' => $paymentId,
                'limit_amount' => $amount,
            ]);
            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Payment is not refundable or amount exceeds the remaining balance.');
            }

            $insert = $this->db->prepare(
                'INSERT INTO payment_refunds (payment_id, amount, reason, idempotency_key, created_at)
                 VALUES (:payment_id, :amount, :reason, :idempotency_key, CURRENT_TIMESTAMP)'
            );
            $insert->execute([
                'payment_id' => $paymentId,
                'amount' => $amount,
                'reason' => $reason,
                'idempotency_key' => $idempotencyKey,
            ]);
            $refundId = (int) $this->db->lastInsertId();
            $this->db->commit();

            $result = $this->db->prepare('SELECT * FROM payment_refunds WHERE id = :id');
            $result->execute(['id' => $refundId]);
            $refund = $result->fetch();
            if ($refund === false) {
                throw new RuntimeException('Refund record not found after creation.');
            }

            return $refund;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    /** @return array<int, array<string, mixed>> */
    public function refunds(int $paymentId): array
    {
        $statement = $this->db->prepare(
            'SELECT * FROM payment_refunds WHERE payment_id = :payment_id ORDER BY id ASC'
        );
        $statement->execute(['payment_id' => $paymentId]);

        return $statement->fetchAll();
    }

    private function findPaymentByKey(string $key): ?array
    {
        $statement = $this->db->prepare('SELECT * FROM payments WHERE idempotency_key = :key');
        $statement->execute(['key' => $key]);
        $payment = $statement->fetch();

        return $payment === false ? null : $payment;
    }

    private function assertPositiveAmount(int $amount): void
    {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Amount must be greater than zero.');
        }
    }
}