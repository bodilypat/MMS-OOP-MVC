<?php

/** Data-access model for pharmacy inventory records. */
class Pharmacy
{
	private PDO $db;
	private string $table = 'pharmacy';

	public function __construct(PDO $db)
	{
		$this->db = $db;
	}

	public function getAll(): array
	{
		$stmt = $this->db->query("SELECT * FROM {$this->table} ORDER BY medicine_name ASC");
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}

	public function getById(int $id): ?array
	{
		$stmt = $this->db->prepare("SELECT * FROM {$this->table} WHERE id = :id LIMIT 1");
		$stmt->execute(['id' => $id]);
		$record = $stmt->fetch(PDO::FETCH_ASSOC);
		return $record ?: null;
	}

	public function search(string $query): array
	{
		$stmt = $this->db->prepare(
			"SELECT * FROM {$this->table}
			 WHERE medicine_name LIKE :query OR category LIKE :query
			 ORDER BY medicine_name ASC"
		);
		$stmt->execute(['query' => '%' . $query . '%']);
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}

	public function create(array $data): int
	{
		$stmt = $this->db->prepare(
			"INSERT INTO {$this->table}
				(medicine_name, category, manufacturer, batch_number, expiry_date, quantity, unit_price)
			 VALUES
				(:medicine_name, :category, :manufacturer, :batch_number, :expiry_date, :quantity, :unit_price)"
		);
		$stmt->execute([
			'medicine_name' => $data['medicine_name'],
			'category' => $data['category'] ?? null,
			'manufacturer' => $data['manufacturer'] ?? null,
			'batch_number' => $data['batch_number'] ?? null,
			'expiry_date' => $data['expiry_date'] ?? null,
			'quantity' => $data['quantity'] ?? 0,
			'unit_price' => $data['unit_price'] ?? 0,
		]);
		return (int) $this->db->lastInsertId();
	}

	public function update(int $id, array $data): bool
	{
		$allowed = [
			'medicine_name', 'category', 'manufacturer', 'batch_number',
			'expiry_date', 'quantity', 'unit_price',
		];
		$sets = [];
		$params = ['id' => $id];
		foreach ($allowed as $field) {
			if (array_key_exists($field, $data)) {
				$sets[] = "{$field} = :{$field}";
				$params[$field] = $data[$field];
			}
		}
		if ($sets === []) {
			return false;
		}

		$stmt = $this->db->prepare(
			"UPDATE {$this->table} SET " . implode(', ', $sets) . ' WHERE id = :id'
		);
		$stmt->execute($params);
		return $stmt->rowCount() > 0;
	}

	public function delete(int $id): bool
	{
		$stmt = $this->db->prepare("DELETE FROM {$this->table} WHERE id = :id");
		$stmt->execute(['id' => $id]);
		return $stmt->rowCount() > 0;
	}

	public function getLowStock(int $threshold): array
	{
		$stmt = $this->db->prepare(
			"SELECT * FROM {$this->table} WHERE quantity <= :threshold ORDER BY quantity ASC"
		);
		$stmt->execute(['threshold' => $threshold]);
		return $stmt->fetchAll(PDO::FETCH_ASSOC);
	}
}
