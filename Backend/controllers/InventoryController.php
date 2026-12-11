<!-- 
  InventoryController.php
  Handles CRUD operations for inventory items and stock movements in the medical management system.
 -->
  
<?php
declare(strict_types=1);

// OOP-MVC Medical Management System
// Handles inventory item CRUD and stock movement operations.

/**
 * Inventory API controller. Expects inventory_items and inventory_movements
 * tables; authentication and authorization should be enforced by middleware.
 */
final class InventoryController
{
    public function __construct(private PDO $db)
    {
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function index(array $query = []): array
    {
        $limit = max(1, min(100, (int) ($query['limit'] ?? 50)));
        $offset = max(0, (int) ($query['offset'] ?? 0));
        $search = trim((string) ($query['search'] ?? ''));
        $lowStockOnly = filter_var($query['low_stock'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $sql = 'SELECT id, name, sku, category, quantity, unit, expiration_date,
                       reorder_level, created_at, updated_at
                FROM inventory_items WHERE is_active = 1';
        $params = [];
        if ($search !== '') {
            // Use distinct placeholders for compatibility with native PDO prepares.
            $sql .= ' AND (name LIKE :name_search OR sku LIKE :sku_search)';
            $params['name_search'] = '%' . $search . '%';
            $params['sku_search'] = '%' . $search . '%';
        }
        if ($lowStockOnly) {
            $sql .= ' AND quantity <= reorder_level';
        }
        $sql .= ' ORDER BY name LIMIT :limit OFFSET :offset';

        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value, PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $this->ok($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function show(int $id): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, name, sku, category, quantity, unit, expiration_date,
                    reorder_level, created_at, updated_at
             FROM inventory_items WHERE id = :id AND is_active = 1'
        );
        $stmt->execute(['id' => $id]);
        $item = $stmt->fetch(PDO::FETCH_ASSOC);

        return $item ? $this->ok($item) : $this->error(404, 'Inventory item not found.');
    }

    public function store(array $input): array
    {
        $data = $this->validate($input, true);
        if (isset($data['error'])) {
            return $this->error(422, $data['error']);
        }

        try {
            $stmt = $this->db->prepare(
                'INSERT INTO inventory_items
                    (name, sku, category, quantity, unit, expiration_date, reorder_level, is_active)
                 VALUES (:name, :sku, :category, :quantity, :unit, :expiration_date, :reorder_level, 1)'
            );
            $stmt->execute($data);
            return $this->show((int) $this->db->lastInsertId());
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                return $this->error(409, 'An item with that SKU already exists.');
            }
            return $this->error(500, 'Unable to save inventory item.');
        }
    }

    public function update(int $id, array $input): array
    {
        $data = $this->validate($input, false);
        if (isset($data['error'])) {
            return $this->error(422, $data['error']);
        }
        if ($data === []) {
            return $this->error(422, 'At least one editable field is required.');
        }

        $assignments = [];
        foreach (array_keys($data) as $field) {
            $assignments[] = $field . ' = :' . $field;
        }
        $assignments[] = 'updated_at = CURRENT_TIMESTAMP';

        try {
            $data['id'] = $id;
            $stmt = $this->db->prepare(
                'UPDATE inventory_items SET ' . implode(', ', $assignments) .
                ' WHERE id = :id AND is_active = 1'
            );
            $stmt->execute($data);
            return $stmt->rowCount() > 0 || $this->exists($id)
                ? $this->show($id)
                : $this->error(404, 'Inventory item not found.');
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                return $this->error(409, 'An item with that SKU already exists.');
            }
            return $this->error(500, 'Unable to update inventory item.');
        }
    }

    /** Soft-delete: inventory history remains available for audit purposes. */
    public function destroy(int $id): array
    {
        $stmt = $this->db->prepare(
            'UPDATE inventory_items SET is_active = 0, updated_at = CURRENT_TIMESTAMP
             WHERE id = :id AND is_active = 1'
        );
        $stmt->execute(['id' => $id]);

        return $stmt->rowCount() === 1
            ? ['status' => 204, 'data' => null]
            : $this->error(404, 'Inventory item not found.');
    }

    /** Adjust stock by a signed quantity and record the change atomically. */
    public function adjustStock(int $id, array $input): array
    {
        $delta = filter_var($input['quantity'] ?? null, FILTER_VALIDATE_INT);
        $reason = trim((string) ($input['reason'] ?? ''));
        if ($delta === false || $delta === 0 || $reason === '' || strlen($reason) > 255) {
            return $this->error(422, 'A non-zero integer quantity and reason (max 255 chars) are required.');
        }

        try {
            $this->db->beginTransaction();
            $stmt = $this->db->prepare(
                'SELECT quantity FROM inventory_items
                 WHERE id = :id AND is_active = 1 FOR UPDATE'
            );
            $stmt->execute(['id' => $id]);
            $item = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$item) {
                $this->db->rollBack();
                return $this->error(404, 'Inventory item not found.');
            }

            $currentQuantity = (int) $item['quantity'];
            if ($delta < -$currentQuantity || $delta > PHP_INT_MAX - $currentQuantity) {
                $this->db->rollBack();
                return $this->error(409, 'Stock adjustment would produce an invalid quantity.');
            }
            $newQuantity = $currentQuantity + $delta;

            $update = $this->db->prepare(
                'UPDATE inventory_items SET quantity = :quantity, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
            );
            $update->execute(['quantity' => $newQuantity, 'id' => $id]);
            $movement = $this->db->prepare(
                'INSERT INTO inventory_movements (inventory_item_id, quantity_change, reason)
                 VALUES (:id, :change, :reason)'
            );
            $movement->execute(['id' => $id, 'change' => $delta, 'reason' => $reason]);
            $this->db->commit();

            return $this->show($id);
        } catch (PDOException) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            return $this->error(500, 'Unable to adjust inventory stock.');
        }
    }

    private function validate(array $input, bool $required): array
    {
        $fields = ['name', 'sku', 'category', 'unit', 'expiration_date', 'reorder_level'];
        $data = [];
        foreach ($fields as $field) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            $value = $input[$field];
            if (in_array($field, ['name', 'sku', 'category', 'unit'], true)) {
                $value = trim((string) $value);
                if ($value === '' || strlen($value) > 120) {
                    return ['error' => ucfirst($field) . ' must be between 1 and 120 characters.'];
                }
            } elseif ($field === 'expiration_date') {
                if ($value !== null && (!$this->isDate((string) $value))) {
                    return ['error' => 'Expiration date must use YYYY-MM-DD format or be null.'];
                }
            } else {
                $value = filter_var($value, FILTER_VALIDATE_INT);
                if ($value === false || $value < 0) {
                    return ['error' => 'Reorder level must be a non-negative integer.'];
                }
            }
            $data[$field] = $value;
        }

        if ($required) {
            foreach (['name', 'sku', 'category', 'unit'] as $field) {
                if (!isset($data[$field])) {
                    return ['error' => ucfirst($field) . ' is required.'];
                }
            }
            $quantity = filter_var($input['quantity'] ?? 0, FILTER_VALIDATE_INT);
            if ($quantity === false || $quantity < 0) {
                return ['error' => 'Quantity must be a non-negative integer.'];
            }
            $data['quantity'] = $quantity;
            $data['reorder_level'] ??= 0;
            $data['expiration_date'] ??= null;
        } elseif (array_key_exists('quantity', $input)) {
            return ['error' => 'Use the stock adjustment endpoint to change quantity.'];
        }

        return $data;
    }

    private function isDate(string $value): bool
    {
        $date = DateTime::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value;
    }

    private function exists(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM inventory_items WHERE id = :id AND is_active = 1');
        $stmt->execute(['id' => $id]);
        return (bool) $stmt->fetchColumn();
    }

    private function ok(mixed $data): array
    {
        return ['status' => 200, 'data' => $data];
    }

    private function error(int $status, string $message): array
    {
        return ['status' => $status, 'error' => $message];
    }
}