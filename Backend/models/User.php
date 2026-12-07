<?php

declare(strict_types=1);

namespace App\Models;

use InvalidArgumentException;
use PDO;

/** PDO model for user records in the medical management system. */
final class User
{
	public function __construct(private PDO $db)
	{
		$this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$this->db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
	}

	public function create(string $name, string $email, string $password, string $role = 'patient'): int
	{
		$name = trim($name);
		$email = strtolower(trim($email));
		if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
			throw new InvalidArgumentException('Name, valid email, and password are required.');
		}

		$stmt = $this->db->prepare(
			'INSERT INTO users (name, email, password, role, created_at, updated_at)
			 VALUES (:name, :email, :password, :role, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
		);
		$stmt->execute([
			'name' => $name,
			'email' => $email,
			'password' => password_hash($password, PASSWORD_DEFAULT),
			'role' => $role,
		]);

		return (int) $this->db->lastInsertId();
	}

	/** User data without the password hash. */
	public function findById(int $id): ?array
	{
		$stmt = $this->db->prepare(
			'SELECT id, name, email, role, created_at, updated_at FROM users WHERE id = :id LIMIT 1'
		);
		$stmt->execute(['id' => $id]);
		return $stmt->fetch() ?: null;
	}

	/** Use password_verify() on the hash returned for authentication. */
	public function findByEmail(string $email): ?array
	{
		$stmt = $this->db->prepare(
			'SELECT id, name, email, password, role FROM users WHERE email = :email LIMIT 1'
		);
		$stmt->execute(['email' => strtolower(trim($email))]);
		return $stmt->fetch() ?: null;
	}

	public function getAll(int $limit = 100, int $offset = 0): array
	{
		$limit = max(1, min($limit, 500));
		$offset = max(0, $offset);
		$stmt = $this->db->prepare(
			'SELECT id, name, email, role, created_at, updated_at
			 FROM users ORDER BY id DESC LIMIT :limit OFFSET :offset'
		);
		$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
		$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
		$stmt->execute();
		return $stmt->fetchAll();
	}

	/** Update provided fields only. Passwords are always stored as hashes. */
	public function update(int $id, array $data): bool
	{
		$fields = array_intersect_key($data, array_flip(['name', 'email', 'password', 'role']));
		if ($fields === []) {
			return false;
		}
		if (isset($fields['name'])) {
			$fields['name'] = trim((string) $fields['name']);
			if ($fields['name'] === '') {
				throw new InvalidArgumentException('Name cannot be empty.');
			}
		}
		if (isset($fields['email'])) {
			$fields['email'] = strtolower(trim((string) $fields['email']));
			if (!filter_var($fields['email'], FILTER_VALIDATE_EMAIL)) {
				throw new InvalidArgumentException('A valid email address is required.');
			}
		}
		if (isset($fields['password'])) {
			if (!is_string($fields['password']) || $fields['password'] === '') {
				throw new InvalidArgumentException('Password cannot be empty.');
			}
			$fields['password'] = password_hash($fields['password'], PASSWORD_DEFAULT);
		}

		$assignments = [];
		foreach (array_keys($fields) as $field) {
			$assignments[] = $field . ' = :' . $field;
		}
		$assignments[] = 'updated_at = CURRENT_TIMESTAMP';
		$stmt = $this->db->prepare('UPDATE users SET ' . implode(', ', $assignments) . ' WHERE id = :id');
		$fields['id'] = $id;
		$stmt->execute($fields);
		return $stmt->rowCount() > 0;
	}

	public function delete(int $id): bool
	{
		$stmt = $this->db->prepare('DELETE FROM users WHERE id = :id');
		$stmt->execute(['id' => $id]);
		return $stmt->rowCount() > 0;
	}
}
