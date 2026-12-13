<!-- 
    OOP MVC Medical Management System
    business logic for payment management
    services/PaymentService.php
 -->
<?php
    class PaymentService {
        private $payments = [];
        private $ledger = [];

        public function processPayment(array $paymentData) {
            if (!isset($paymentData['amount']) || !isset($paymentData['method']) ||
                !is_string($paymentData['method']) || trim($paymentData['method']) === '') {
                throw new InvalidArgumentException('A positive amount and payment method are required');
            }

            $amountCents = $this->toCents($paymentData['amount'], 'Payment amount');
            $currency = strtoupper($paymentData['currency'] ?? 'USD');
            if (!preg_match('/^[A-Z]{3}$/', $currency)) {
                throw new InvalidArgumentException('Currency must be a three-letter code');
            }

            $transactionId = bin2hex(random_bytes(16));
            $payment = [
                'status' => 'success',
                'transaction_id' => $transactionId,
                'amount' => $amountCents / 100,
                'currency' => $currency,
                'method' => trim($paymentData['method']),
                'refunded_amount' => 0.00
            ];

            $this->payments[$transactionId] = $payment;
            $this->ledger[$transactionId] = [
                'transaction_id' => $transactionId,
                'type' => 'payment',
                'amount_cents' => $amountCents,
                'currency' => $currency,
                'original_transaction_id' => $transactionId
            ];

            return $payment;
        }

        public function refundPayment(string $transactionId, mixed $amount = null) {
            if (!isset($this->payments[$transactionId])) {
                throw new InvalidArgumentException('Payment transaction not found');
            }

            $payment = $this->payments[$transactionId];
            $paidCents = (int) round($payment['amount'] * 100);
            $refundedCents = (int) round($payment['refunded_amount'] * 100);
            $refundCents = $amount === null
                ? $paidCents - $refundedCents
                : $this->toCents($amount, 'Refund amount');

            if ($refundCents < 1 || $refundCents > $paidCents - $refundedCents) {
                throw new InvalidArgumentException('Refund exceeds the remaining payment balance');
            }

            $refundId = bin2hex(random_bytes(16));
            $refundedCents += $refundCents;
            $payment['refunded_amount'] = $refundedCents / 100;
            $payment['status'] = $refundedCents === $paidCents ? 'refunded' : 'partially_refunded';
            $this->payments[$transactionId] = $payment;
            $this->ledger[$refundId] = [
                'transaction_id' => $refundId,
                'type' => 'refund',
                'amount_cents' => $refundCents,
                'currency' => $payment['currency'],
                'original_transaction_id' => $transactionId
            ];

            return [
                'status' => 'success',
                'refund_id' => $refundId,
                'transaction_id' => $transactionId,
                'refund_amount' => $refundCents / 100,
                'total_refunded' => $payment['refunded_amount'],
                'currency' => $payment['currency']
            ];
        }

        /** Compare statement rows against the local payment and refund ledger. */
        public function reconcile(array $statementTransactions) {
            $matched = [];
            $discrepancies = [];
            $unmatched = [];
            $seen = [];

            foreach ($statementTransactions as $row) {
                if (!is_array($row) || empty($row['transaction_id']) ||
                    !isset($row['amount'], $row['currency'])) {
                    $discrepancies[] = ['transaction' => $row, 'reason' => 'invalid_statement_row'];
                    continue;
                }

                $id = (string) $row['transaction_id'];
                if (isset($seen[$id])) {
                    $discrepancies[] = ['transaction_id' => $id, 'reason' => 'duplicate_statement_transaction'];
                    continue;
                }
                $seen[$id] = true;

                if (!isset($this->ledger[$id])) {
                    $unmatched[] = $row;
                    continue;
                }

                try {
                    $statementCents = $this->toCents($row['amount'], 'Statement amount');
                } catch (InvalidArgumentException $exception) {
                    $discrepancies[] = ['transaction_id' => $id, 'reason' => 'invalid_statement_amount'];
                    continue;
                }

                $local = $this->ledger[$id];
                $statementType = strtolower((string) ($row['type'] ?? 'payment'));
                if ($statementCents !== $local['amount_cents'] ||
                    strtoupper((string) $row['currency']) !== $local['currency'] ||
                    $statementType !== $local['type']) {
                    $discrepancies[] = [
                        'transaction_id' => $id,
                        'reason' => 'amount_currency_or_type_mismatch',
                        'expected_amount' => $local['amount_cents'] / 100,
                        'expected_currency' => $local['currency'],
                        'expected_type' => $local['type']
                    ];
                    continue;
                }

                $matched[] = $id;
            }

            $missing = array_values(array_diff(array_keys($this->ledger), array_keys($seen)));
            return [
                'matched' => $matched,
                'discrepancies' => $discrepancies,
                'unmatched_statement_transactions' => $unmatched,
                'missing_statement_transactions' => $missing,
                'is_reconciled' => count($discrepancies) === 0 && count($unmatched) === 0 && count($missing) === 0
            ];
        }

        private function toCents($amount, string $label) {
            if (!is_numeric($amount) || !is_finite((float) $amount) || (float) $amount <= 0) {
                throw new InvalidArgumentException($label . ' must be a positive number');
            }

            $cents = (int) round((float) $amount * 100);
            if ($cents < 1) {
                throw new InvalidArgumentException($label . ' must be at least one cent');
            }
            return $cents;
        }
    }

?>


