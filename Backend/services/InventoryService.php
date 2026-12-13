<?php
declare(strict_types=1);
/*  
  OOP MVC Medical Management System
  Business Logic for Inventory Services
  services/InventoryService.php
 */
namespace App\Backend\Services;
use PDO;

final class InventoryService
{
	public function __construct(private readonly PDO $db)
	{
		$this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	}

	/** Apply a stock receipt or issue and record the corresponding movement. */
	public function adjustStock(int $productId, int $quantity, string $type, ?string $notes = null): int
	{
		if ($productId < 1 || $quantity < 1) {
			throw new \InvalidArgumentException('Product ID and quantity must be positive.');
		}

		$type = strtoupper(trim($type));
		if (!in_array($type, ['IN', 'OUT'], true)) {
			throw new \InvalidArgumentException('Movement type must be IN or OUT.');
		}

		$this->db->beginTransaction();
		try {
			$stockQuery = $this->db->prepare(
				' SELECT stock_quantity FROM products WHERE id = :id FOR UPDATE'
			);
			$stockQuery->execute(['id' => $productId]);
			$currentStock = $stockQuery->fetchColumn();
			if ($currentStock === false) {
				throw new \DomainException('Product not found.');
			}

			$newStock = (int) $currentStock + ($type === 'IN' ? $quantity : -$quantity);
			if ($newStock < 0) {
				throw new \DomainException('Insufficient stock.');
			}

			$update = $this->db->prepare('UPDATE products SET stock_quantity = :stock WHERE id = :id');
			$update->execute(['stock' => $newStock, 'id' => $productId]);

			$movement = $this->db->prepare(
				'INSERT INTO stock_movements (product_id, movement_type, quantity, notes, created_at) '
				. 'VALUES (:product_id, :type, :quantity, :notes, CURRENT_TIMESTAMP)'
			);
			$movement->execute([
				'product_id' => $productId,
				'type' => $type,
				'quantity' => $quantity,
				'notes' => $notes,
			]);

			$this->db->commit();
			return $newStock;
		} catch (\Throwable $exception) {
			if ($this->db->inTransaction()) {
				$this->db->rollBack();
			}
			throw $exception;
		}
	}
}






