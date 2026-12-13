<?php

declare(strict_types=1);

namespace App\Backend\Services;

use PDO;
use RuntimeException;
use Throwable;

/** Transactional prescription fulfillment and medication dispensing workflow. */
final class PharmacyService
{
	public function __construct(private readonly PDO $db)
	{
		$this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	}

	/**
	 * Dispense prescription items after validating the prescription and stock.
	 *
	 * @param array<int, int> $items Map of prescription_item_id => quantity
	 * @return array{dispensing_id: int, prescription_status: string}
	 */
	public function dispense(
		int $prescriptionId,
		int $pharmacyId,
		int $pharmacistId,
		array $items,
		string $idempotencyKey
	): array {
		if ($prescriptionId < 1 || $pharmacyId < 1 || $pharmacistId < 1 || $items === []) {
			throw new RuntimeException('Valid prescription, pharmacy, pharmacist, and items are required.');
		}
		$idempotencyKey = trim($idempotencyKey);
		if ($idempotencyKey === '' || strlen($idempotencyKey) > 128) {
			throw new RuntimeException('A valid idempotency key is required.');
		}
		foreach ($items as $itemId => $quantity) {
			if (!is_int($itemId) || $itemId < 1 || !is_int($quantity) || $quantity < 1) {
				throw new RuntimeException('Item IDs and quantities must be positive integers.');
			}
		}

		$this->db->beginTransaction();
		try {
			$findExisting = $this->db->prepare(
				'SELECT d.id, d.prescription_id, d.pharmacy_id, d.pharmacist_id, p.status AS prescription_status
				 FROM dispensings d
				 INNER JOIN prescriptions p ON p.id = d.prescription_id
				 WHERE d.idempotency_key = :key FOR UPDATE'
			);
			$findExisting->execute(['key' => $idempotencyKey]);
			$existing = $findExisting->fetch(PDO::FETCH_ASSOC);
			if ($existing !== false) {
				if ((int) $existing['prescription_id'] !== $prescriptionId
					|| (int) $existing['pharmacy_id'] !== $pharmacyId
					|| (int) $existing['pharmacist_id'] !== $pharmacistId
				) {
					throw new RuntimeException('Idempotency key is already used for a different dispensing request.');
				}
				$this->db->commit();
				return [
					'dispensing_id' => (int) $existing['id'],
					'prescription_status' => (string) $existing['prescription_status'],
				];
			}

			$query = $this->db->prepare(
				'SELECT status, expires_at FROM prescriptions WHERE id = :id FOR UPDATE'
			);
			$query->execute(['id' => $prescriptionId]);
			$prescription = $query->fetch(PDO::FETCH_ASSOC);
			if ($prescription === false || !in_array($prescription['status'], ['active', 'partially_filled'], true)) {
				throw new RuntimeException('Prescription is not available for dispensing.');
			}
			if ($prescription['expires_at'] !== null && strtotime((string) $prescription['expires_at']) < time()) {
				throw new RuntimeException('Prescription has expired.');
			}

			$validated = [];
			foreach ($items as $itemId => $quantity) {
				$lineQuery = $this->db->prepare(
					'SELECT medication_id, quantity, dispensed_quantity FROM prescription_items
					 WHERE id = :item_id AND prescription_id = :prescription_id FOR UPDATE'
				);
				$lineQuery->execute(['item_id' => $itemId, 'prescription_id' => $prescriptionId]);
				$line = $lineQuery->fetch(PDO::FETCH_ASSOC);
				if ($line === false || $quantity > (int) $line['quantity'] - (int) $line['dispensed_quantity']) {
					throw new RuntimeException('Requested quantity exceeds the valid remaining prescription quantity.');
				}

				$stockQuery = $this->db->prepare(
					'SELECT quantity FROM inventory WHERE pharmacy_id = :pharmacy AND medication_id = :medication FOR UPDATE'
				);
				$stockQuery->execute(['pharmacy' => $pharmacyId, 'medication' => (int) $line['medication_id']]);
				$stock = $stockQuery->fetch(PDO::FETCH_ASSOC);
				if ($stock === false || (int) $stock['quantity'] < $quantity) {
					throw new RuntimeException('Insufficient medication inventory.');
				}
				$validated[] = ['item_id' => $itemId, 'medication_id' => (int) $line['medication_id'], 'quantity' => $quantity];
			}

			$create = $this->db->prepare(
				'INSERT INTO dispensings (prescription_id, pharmacy_id, pharmacist_id, idempotency_key, status, dispensed_at)
				 VALUES (:prescription, :pharmacy, :pharmacist, :key, :status, CURRENT_TIMESTAMP)'
			);
			$create->execute([
				'prescription' => $prescriptionId,
				'pharmacy' => $pharmacyId,
				'pharmacist' => $pharmacistId,
				'key' => $idempotencyKey,
				'status' => 'completed',
			]);
			$dispensingId = (int) $this->db->lastInsertId();

			foreach ($validated as $line) {
				$stockUpdate = $this->db->prepare(
					'UPDATE inventory SET quantity = quantity - :quantity
					 WHERE pharmacy_id = :pharmacy AND medication_id = :medication AND quantity >= :quantity'
				);
				$stockUpdate->execute([
					'quantity' => $line['quantity'], 'pharmacy' => $pharmacyId, 'medication' => $line['medication_id'],
				]);
				if ($stockUpdate->rowCount() !== 1) {
					throw new RuntimeException('Inventory changed; retry dispensing.');
				}

				$lineUpdate = $this->db->prepare(
					'UPDATE prescription_items SET dispensed_quantity = dispensed_quantity + :quantity WHERE id = :id'
				);
				$lineUpdate->execute(['quantity' => $line['quantity'], 'id' => $line['item_id']]);

				$record = $this->db->prepare(
					'INSERT INTO dispensing_items (dispensing_id, prescription_item_id, medication_id, quantity)
					 VALUES (:dispensing, :item, :medication, :quantity)'
				);
				$record->execute([
					'dispensing' => $dispensingId, 'item' => $line['item_id'],
					'medication' => $line['medication_id'], 'quantity' => $line['quantity'],
				]);
			}

			$remaining = $this->db->prepare(
				'SELECT COUNT(*) FROM prescription_items WHERE prescription_id = :id AND dispensed_quantity < quantity'
			);
			$remaining->execute(['id' => $prescriptionId]);
			$status = (int) $remaining->fetchColumn() === 0 ? 'filled' : 'partially_filled';
			$updatePrescription = $this->db->prepare('UPDATE prescriptions SET status = :status WHERE id = :id');
			$updatePrescription->execute(['status' => $status, 'id' => $prescriptionId]);

			$audit = $this->db->prepare(
				'INSERT INTO audit_logs (actor_id, action, entity_type, entity_id, created_at)
				 VALUES (:actor, :action, :type, :entity, CURRENT_TIMESTAMP)'
			);
			$audit->execute([
				'actor' => $pharmacistId, 'action' => 'medication_dispensed',
				'type' => 'dispensing', 'entity' => $dispensingId,
			]);

			$this->db->commit();
			return ['dispensing_id' => $dispensingId, 'prescription_status' => $status];
		} catch (Throwable $error) {
			if ($this->db->inTransaction()) {
				$this->db->rollBack();
			}
			throw $error;
		}
	}
}
