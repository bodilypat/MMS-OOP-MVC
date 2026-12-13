<?php

declare(strict_types=1);

namespace Backend\Services;

use DateTimeImmutable;
use InvalidArgumentException;

/** Validates and prepares prescription data for persistence. */
final class PrescriptionService
{
	/**
	 * @param array<string, mixed> $data
	 * @return array<string, string> Errors keyed by field; empty when valid.
	 */
	public function validate(array $data): array
	{
		$errors = [];

		if (!$this->isInteger($data['patient_id'] ?? null) || (int) $data['patient_id'] < 1) {
			$errors['patient_id'] = 'A positive patient ID is required.';
		}

		foreach (['medication', 'dosage', 'frequency'] as $field) {
			$value = $data[$field] ?? null;
			if (!is_string($value) || trim($value) === '') {
				$errors[$field] = ucfirst($field) . ' is required.';
			} elseif (strlen(trim($value)) > 255) {
				$errors[$field] = ucfirst($field) . ' must be 255 characters or fewer.';
			}
		}

		if (!$this->isInteger($data['duration_days'] ?? null) || (int) $data['duration_days'] < 1) {
			$errors['duration_days'] = 'Duration must be a positive whole number of days.';
		}

		if (!isset($data['quantity']) || !is_numeric($data['quantity']) || !is_finite((float) $data['quantity']) || (float) $data['quantity'] <= 0) {
			$errors['quantity'] = 'Quantity must be a positive number.';
		}

		if (isset($data['refills']) && (!$this->isInteger($data['refills']) || (int) $data['refills'] < 0)) {
			$errors['refills'] = 'Refills must be a non-negative whole number.';
		}

		if (isset($data['instructions']) && $data['instructions'] !== null) {
			if (!is_string($data['instructions'])) {
				$errors['instructions'] = 'Instructions must be text of 2000 characters or fewer.';
			} elseif (strlen($data['instructions']) > 2000) {
				$errors['instructions'] = 'Instructions must be text of 2000 characters or fewer.';
			}
		}

		if (isset($data['prescribed_at']) && !$this->isValidDate($data['prescribed_at'])) {
			$errors['prescribed_at'] = 'Prescribed date must be a valid date/time.';
		}

		return $errors;
	}

	/**
	 * Validate and normalize a payload. Throws with field errors if invalid.
	 * @param array<string, mixed> $data
	 * @return array<string, int|float|string|null>
	 */
	public function create(array $data): array
	{
		$errors = $this->validate($data);
		if ($errors !== []) {
			throw new InvalidArgumentException(json_encode($errors, JSON_UNESCAPED_SLASHES) ?: 'Invalid prescription data.');
		}

		return [
			'patient_id' => (int) $data['patient_id'],
			'medication' => trim($data['medication']),
			'dosage' => trim($data['dosage']),
			'frequency' => trim($data['frequency']),
			'duration_days' => (int) $data['duration_days'],
			'quantity' => (float) $data['quantity'],
			'refills' => isset($data['refills']) ? (int) $data['refills'] : 0,
			'instructions' => isset($data['instructions']) ? trim($data['instructions']) : null,
			'prescribed_at' => isset($data['prescribed_at'])
				? (new DateTimeImmutable($data['prescribed_at']))->format(DATE_ATOM)
				: (new DateTimeImmutable())->format(DATE_ATOM),
		];
	}

	private function isInteger(mixed $value): bool
	{
		return filter_var($value, FILTER_VALIDATE_INT) !== false;
	}

	private function isValidDate(mixed $value): bool
	{
		if (!is_string($value) || trim($value) === '') {
			return false;
		}

		try {
			new DateTimeImmutable($value);
			return true;
		} catch (\Exception) {
			return false;
		}
	}
}
