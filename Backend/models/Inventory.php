<?php

/** Product, stock, and stock-movement operations. */
class Inventory
{
	/** @var PDO */
	private $db;

	public function __construct(PDO $db)
	{
		$this->db = $db;
		$this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	}

	public function createProduct(string $name, string $sku, ?string $description = null): int
	{
		$name = trim($name);
		$sku = trim($sku);
		if ($name === '' || $sku === '') {
			throw new InvalidArgumentException('Product name and SKU are required.');
		}

		$this->db->beginTransaction();
		try {
			$stmt = $this->db->prepare(
				'INSERT INTO products (name, sku, description, created_at)
				 VALUES (:name, :sku, :description, CURRENT_TIMESTAMP)'
			);
			$stmt->execute([':name' => $name, ':sku' => $sku, ':description' => $description]);
			$id = (int) $this->db->lastInsertId();

			$stmt = $this->db->prepare('INSERT INTO stock (product_id, quantity) VALUES (:id, 0)');
			$stmt->execute([':id' => $id]);
			$this->db->commit();
			return $id;
		} catch (Throwable $e) {
			if ($this->db->inTransaction()) {
				$this->db->rollBack();
			}
			throw $e;
		}
	}

	public function getProducts(): array
	{
		$stmt = $this->db->query(
			'SELECT p.id, p.name, p.sku, p.description, COALESCE(s.quantity, 0) AS stock
			 FROM products p LEFT JOIN stock s ON s.product_id = p.id
			 ORDER BY p.name, p.id'
		);
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}

	public function getProduct(int $id): ?array
	{
		$stmt = $this->db->prepare(
			'SELECT p.id, p.name, p.sku, p.description, COALESCE(s.quantity, 0) AS stock
			 FROM products p LEFT JOIN stock s ON s.product_id = p.id WHERE p.id = :id'
		);
		$stmt->execute([':id' => $id]);
		$product = $stmt->fetch(PDO::FETCH_ASSOC);
		return $product ?: null;
	}

	public function updateProduct(int $id, string $name, string $sku, ?string $description = null): bool
	{
		$name = trim($name);
		$sku = trim($sku);
		if ($name === '' || $sku === '') {
			throw new InvalidArgumentException('Product name and SKU are required.');
		}
		$stmt = $this->db->prepare(
			'UPDATE products SET name = :name, sku = :sku, description = :description WHERE id = :id'
		);
		$stmt->execute([':name' => $name, ':sku' => $sku, ':description' => $description, ':id' => $id]);
		return $stmt->rowCount() > 0;
	}

	/**
	 * Record an "in", "out", or signed "adjustment" movement.
	 * Returns the new movement ID; insufficient stock is rejected.
	 */
	public function moveStock(
		int $productId,
		string $type,
		int $quantity,
		?string $reference = null,
		?string $notes = null
	): int {
		$type = strtolower(trim($type));
		if (!in_array($type, ['in', 'out', 'adjustment'], true)) {
			throw new InvalidArgumentException('Movement type must be in, out, or adjustment.');
		}
		if (($type === 'in' || $type === 'out') && $quantity <= 0) {
			throw new InvalidArgumentException('In/out quantities must be positive.');
		}
		if ($type === 'adjustment' && $quantity === 0) {
			throw new InvalidArgumentException('Adjustment quantity cannot be zero.');
		}

		$delta = $type === 'out' ? -$quantity : $quantity;
		$this->db->beginTransaction();
		try {
			$stmt = $this->db->prepare('SELECT quantity FROM stock WHERE product_id = :id FOR UPDATE');
			$stmt->execute([':id' => $productId]);
			$current = $stmt->fetchColumn();
			if ($current === false) {
				throw new RuntimeException('Product or stock record was not found.');
			}
			$updated = (int) $current + $delta;
			if ($updated < 0) {
				throw new DomainException('Insufficient stock for this movement.');
			}

			$stmt = $this->db->prepare('UPDATE stock SET quantity = :quantity WHERE product_id = :id');
			$stmt->execute([':quantity' => $updated, ':id' => $productId]);
			$stmt = $this->db->prepare(
				'INSERT INTO stock_movements
					(product_id, movement_type, quantity, reference, notes, created_at)
				 VALUES (:product_id, :type, :quantity, :reference, :notes, CURRENT_TIMESTAMP)'
			);
			$stmt->execute([
				':product_id' => $productId,
				':type' => $type,
				':quantity' => $delta,
				':reference' => $reference,
				':notes' => $notes,
			]);
			$movementId = (int) $this->db->lastInsertId();
			$this->db->commit();
			return $movementId;
		} catch (Throwable $e) {
			if ($this->db->inTransaction()) {
				$this->db->rollBack();
			}
			throw $e;
		}
	}

	public function getStock(int $productId): int
	{
		$stmt = $this->db->prepare('SELECT quantity FROM stock WHERE product_id = :id');
		$stmt->execute([':id' => $productId]);
		$quantity = $stmt->fetchColumn();
		if ($quantity === false) {
			throw new RuntimeException('Product or stock record was not found.');
		}
		return (int) $quantity;
	}

	public function getStockMovements(int $productId): array
	{
		$stmt = $this->db->prepare(
			'SELECT id, product_id, movement_type, quantity, reference, notes, created_at
			 FROM stock_movements WHERE product_id = :id ORDER BY created_at DESC, id DESC'
		);
		$stmt->execute([':id' => $productId]);
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}
}
