<?php

declare(strict_types=1);

namespace Backend\Services;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/** Schedules appointments and prevents overlapping bookings per provider. */
final class AppointmentService
{
	public function __construct(private readonly PDO $db)
	{
		$this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	}

	/** Returns the new appointment ID. */
	public function schedule(int $providerId, int $customerId, DateTimeInterface|string $start, DateTimeInterface|string $end): int
	{
		if ($providerId < 1 || $customerId < 1) {
			throw new InvalidArgumentException('Provider and customer IDs must be positive.');
		}
		[$startAt, $endAt] = $this->normalizeRange($start, $end);

		return $this->withProviderLock($providerId, function () use ($providerId, $customerId, $startAt, $endAt): int {
			return $this->transaction(function () use ($providerId, $customerId, $startAt, $endAt): int {
				$this->assertAvailable($providerId, $startAt, $endAt);
				$insert = $this->db->prepare(
					'INSERT INTO appointments (provider_id, customer_id, start_at, end_at, status, created_at)
					 VALUES (:provider, :customer, :start, :end, \'scheduled\', CURRENT_TIMESTAMP)'
				);
				$insert->execute([
					'provider' => $providerId,
					'customer' => $customerId,
					'start' => $startAt,
					'end' => $endAt,
				]);
				return (int) $this->db->lastInsertId();
			});
		});
	}

	public function reschedule(int $appointmentId, int $providerId, DateTimeInterface|string $start, DateTimeInterface|string $end): void
	{
		if ($appointmentId < 1 || $providerId < 1) {
			throw new InvalidArgumentException('Appointment and provider IDs must be positive.');
		}
		[$startAt, $endAt] = $this->normalizeRange($start, $end);

		$this->withProviderLock($providerId, function () use ($appointmentId, $providerId, $startAt, $endAt): void {
			$this->transaction(function () use ($appointmentId, $providerId, $startAt, $endAt): void {
				$find = $this->db->prepare(
					'SELECT id FROM appointments WHERE id = :id AND provider_id = :provider AND status = \'scheduled\' FOR UPDATE'
				);
				$find->execute(['id' => $appointmentId, 'provider' => $providerId]);
				if ($find->fetchColumn() === false) {
					throw new RuntimeException('Scheduled appointment not found.');
				}

				$this->assertAvailable($providerId, $startAt, $endAt, $appointmentId);
				$update = $this->db->prepare(
					'UPDATE appointments SET start_at = :start, end_at = :end WHERE id = :id AND provider_id = :provider'
				);
				$update->execute([
					'start' => $startAt,
					'end' => $endAt,
					'id' => $appointmentId,
					'provider' => $providerId,
				]);
			});
		});
	}

	public function cancel(int $appointmentId, int $providerId): void
	{
		if ($appointmentId < 1 || $providerId < 1) {
			throw new InvalidArgumentException('Appointment and provider IDs must be positive.');
		}

		$this->withProviderLock($providerId, function () use ($appointmentId, $providerId): void {
			$cancel = $this->db->prepare(
				'UPDATE appointments SET status = \'cancelled\'
				 WHERE id = :id AND provider_id = :provider AND status = \'scheduled\''
			);
			$cancel->execute(['id' => $appointmentId, 'provider' => $providerId]);
			if ($cancel->rowCount() !== 1) {
				throw new RuntimeException('Scheduled appointment not found.');
			}
		});
	}

	private function assertAvailable(int $providerId, string $startAt, string $endAt, ?int $exceptId = null): void
	{
		$sql = "SELECT 1 FROM appointments
				WHERE provider_id = :provider
				  AND status NOT IN ('cancelled', 'rejected')
				  AND start_at < :end AND end_at > :start";
		$params = ['provider' => $providerId, 'start' => $startAt, 'end' => $endAt];
		if ($exceptId !== null) {
			$sql .= ' AND id <> :except';
			$params['except'] = $exceptId;
		}

		$check = $this->db->prepare($sql . ' LIMIT 1');
		$check->execute($params);
		if ($check->fetchColumn() !== false) {
			throw new RuntimeException('Provider is already booked during this time.');
		}
	}

	/** @return array{string, string} */
	private function normalizeRange(DateTimeInterface|string $start, DateTimeInterface|string $end): array
	{
		try {
			$from = $this->formatDate($start);
			$to = $this->formatDate($end);
		} catch (Throwable $e) {
			throw new InvalidArgumentException('Invalid appointment date or time.', 0, $e);
		}
		if (new DateTimeImmutable($from) >= new DateTimeImmutable($to)) {
			throw new InvalidArgumentException('Appointment end must be after its start.');
		}
		return [$from, $to];
	}

	private function formatDate(DateTimeInterface|string $value): string
	{
		$date = $value instanceof DateTimeInterface
			? DateTimeImmutable::createFromInterface($value)
			: new DateTimeImmutable($value);
		return $date->format('Y-m-d H:i:s');
	}

	private function transaction(callable $callback): mixed
	{
		$this->db->beginTransaction();
		try {
			$result = $callback();
			$this->db->commit();
			return $result;
		} catch (Throwable $e) {
			if ($this->db->inTransaction()) {
				$this->db->rollBack();
			}
			throw $e;
		}
	}

	/** MySQL/MariaDB advisory lock serializes concurrent bookings for a provider. */
	private function withProviderLock(int $providerId, callable $callback): mixed
	{
		// MySQL limits advisory lock names to 64 characters. The positive
		// provider ID is unique and keeps this name well below that limit.
		$name = 'appointment:provider:' . $providerId;
		$acquire = $this->db->prepare('SELECT GET_LOCK(:name, 10)');
		$acquire->execute(['name' => $name]);
		if ((int) $acquire->fetchColumn() !== 1) {
			throw new RuntimeException('Could not acquire appointment scheduling lock.');
		}

		try {
			return $callback();
		} finally {
			$release = $this->db->prepare('SELECT RELEASE_LOCK(:name)');
			$release->execute(['name' => $name]);
		}
	}
}
