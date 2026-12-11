	
<?php
/**
 * OOP-MVC Medical Management System
 * controller/PharmacyController.php
 * Handles CRUD operations for medications in the pharmacy.
 */

declare(strict_types=1);

/**
 * Framework-independent pharmacy API controller.
 *
 * Expected `medications` table columns:
 * id, name, strength, form, quantity, reorder_level, expiry_date, created_at, updated_at
 */
final class PharmacyController
{
	public function __construct(private PDO $db)
	{
		$this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$this->db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
	}

	/** GET /medications?search=... */
	public function index(): void
	{
		$search = trim((string) ($_GET['search'] ?? ''));
		$sql = 'SELECT id, name, strength, form, quantity, reorder_level, expiry_date
				FROM medications';
		$params = [];

		if ($search !== '') {
			$sql .= ' WHERE name LIKE :search OR strength LIKE :search OR form LIKE :search';
			$params['search'] = '%' . $search . '%';
		}

		$sql .= ' ORDER BY name ASC';
		$statement = $this->db->prepare($sql);
		$statement->execute($params);
		$this->respond(['data' => $statement->fetchAll(PDO::FETCH_ASSOC)]);
	}

	/** GET /medications/{id} */
	public function show(int $id): void
	{
		$statement = $this->db->prepare(
			'SELECT id, name, strength, form, quantity, reorder_level, expiry_date
			 FROM medications WHERE id = :id'
		);
		$statement->execute(['id' => $id]);
		$medication = $statement->fetch(PDO::FETCH_ASSOC);

		if (!$medication) {
			$this->respond(['error' => 'Medication not found'], 404);
			return;
		}

		$this->respond(['data' => $medication]);
	}

	/** POST /medications */
	public function store(): void
	{
		$input = $this->readJson();
		$errors = $this->validate($input, true);
		if ($errors !== []) {
			$this->respond(['error' => 'Validation failed', 'details' => $errors], 422);
			return;
		}

		$statement = $this->db->prepare(
			'INSERT INTO medications (name, strength, form, quantity, reorder_level, expiry_date)
			 VALUES (:name, :strength, :form, :quantity, :reorder_level, :expiry_date)'
		);
		$statement->execute($this->values($input));

		$this->respond(['message' => 'Medication created', 'id' => (int) $this->db->lastInsertId()], 201);
	}

	/** PUT/PATCH /medications/{id} */
	public function update(int $id): void
	{
		$input = $this->readJson();
		$errors = $this->validate($input, false);
		if ($errors !== []) {
			$this->respond(['error' => 'Validation failed', 'details' => $errors], 422);
			return;
		}

		$allowed = ['name', 'strength', 'form', 'quantity', 'reorder_level', 'expiry_date'];
		$fields = array_values(array_intersect($allowed, array_keys($input)));
		if ($fields === []) {
			$this->respond(['error' => 'No updatable fields supplied'], 422);
			return;
		}

		$sets = array_map(static fn (string $field): string => "$field = :$field", $fields);
		$params = $this->values(array_intersect_key($input, array_flip($fields)));
		$params['id'] = $id;
		$statement = $this->db->prepare(
			'UPDATE medications SET ' . implode(', ', $sets) . ', updated_at = CURRENT_TIMESTAMP WHERE id = :id'
		);
		$statement->execute($params);

		if ($statement->rowCount() === 0 && !$this->exists($id)) {
			$this->respond(['error' => 'Medication not found'], 404);
			return;
		}

		$this->respond(['message' => 'Medication updated']);
	}

	/** DELETE /medications/{id} */
	public function destroy(int $id): void
	{
		$statement = $this->db->prepare('DELETE FROM medications WHERE id = :id');
		$statement->execute(['id' => $id]);

		if ($statement->rowCount() === 0) {
			$this->respond(['error' => 'Medication not found'], 404);
			return;
		}

		$this->respond(['message' => 'Medication deleted']);
	}

	/** POST /medications/{id}/dispense with {"quantity": n} */
	public function dispense(int $id): void
	{
		$input = $this->readJson();
		$quantity = filter_var($input['quantity'] ?? null, FILTER_VALIDATE_INT);
		if ($quantity === false || $quantity === null || $quantity < 1) {
			$this->respond(['error' => 'Quantity must be a positive integer'], 422);
			return;
		}

		try {
			$this->db->beginTransaction();
			$statement = $this->db->prepare(
				'SELECT quantity FROM medications WHERE id = :id FOR UPDATE'
			);
			$statement->execute(['id' => $id]);
			$medication = $statement->fetch(PDO::FETCH_ASSOC);

			if (!$medication) {
				$this->db->rollBack();
				$this->respond(['error' => 'Medication not found'], 404);
				return;
			}
			if ((int) $medication['quantity'] < $quantity) {
				$this->db->rollBack();
				$this->respond(['error' => 'Insufficient stock'], 409);
				return;
			}

			$update = $this->db->prepare(
				'UPDATE medications SET quantity = quantity - :quantity,
				 updated_at = CURRENT_TIMESTAMP WHERE id = :id'
			);
			$update->execute(['quantity' => $quantity, 'id' => $id]);
			$this->db->commit();
			$this->respond(['message' => 'Stock dispensed', 'remaining' => (int) $medication['quantity'] - $quantity]);
		} catch (Throwable) {
			if ($this->db->inTransaction()) {
				$this->db->rollBack();
			}
			$this->respond(['error' => 'Unable to dispense stock'], 500);
		}
	}

	private function validate(array $input, bool $creating): array
	{
		$errors = [];
		$allowed = ['name', 'strength', 'form', 'quantity', 'reorder_level', 'expiry_date'];
		foreach (array_keys($input) as $key) {
			if (!in_array($key, $allowed, true)) {
				$errors[$key] = 'Field is not allowed';
			}
		}

		foreach (['name', 'strength', 'form'] as $field) {
			if ($creating && (!isset($input[$field]) || trim((string) $input[$field]) === '')) {
				$errors[$field] = 'This field is required';
			} elseif (isset($input[$field]) && (!is_string($input[$field]) || trim($input[$field]) === '')) {
				$errors[$field] = 'Must be a non-empty string';
			}
		}

		foreach (['quantity', 'reorder_level'] as $field) {
			if ($creating && !array_key_exists($field, $input)) {
				$errors[$field] = 'This field is required';
			} elseif (array_key_exists($field, $input)) {
				$value = filter_var($input[$field], FILTER_VALIDATE_INT);
				if ($value === false || $value < 0) {
					$errors[$field] = 'Must be a non-negative integer';
				} else {
					$input[$field] = $value;
				}
			}
		}

		if ($creating && !array_key_exists('expiry_date', $input)) {
			$errors['expiry_date'] = 'This field is required';
		} elseif (isset($input['expiry_date'])) {
			$date = DateTime::createFromFormat('!Y-m-d', (string) $input['expiry_date']);
			if (!$date || $date->format('Y-m-d') !== $input['expiry_date']) {
				$errors['expiry_date'] = 'Must use YYYY-MM-DD format';
			}
		}

		return $errors;
	}

	private function values(array $input): array
	{
		$values = [];
		foreach (['name', 'strength', 'form', 'quantity', 'reorder_level', 'expiry_date'] as $field) {
			if (array_key_exists($field, $input)) {
				$values[$field] = is_string($input[$field]) ? trim($input[$field]) : $input[$field];
			}
		}
		return $values;
	}

	private function readJson(): array
	{
		$data = json_decode((string) file_get_contents('php://input'), true);
		if (!is_array($data)) {
			$this->respond(['error' => 'Request body must be a JSON object'], 400);
			exit;
		}
		return $data;
	}

	private function exists(int $id): bool
	{
		$statement = $this->db->prepare('SELECT 1 FROM medications WHERE id = :id');
		$statement->execute(['id' => $id]);
		return (bool) $statement->fetchColumn();
	}

	private function respond(array $body, int $status = 200): void
	{
		http_response_code($status);
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	}
}
