<?php

declare(strict_types=1);

namespace App\Controllers;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Throwable;

/** Aggregate operational reports without exposing patient-identifying data. */
final class ReportController
{
	/** @var callable(string): bool */
	private $authorize;

	/** @param callable(string): bool $authorize */
	public function __construct(
		private readonly PDO $db,
		callable $authorize
	) {
		$this->authorize = $authorize;
	}

	/**
	 * Summarize appointments by status and new patient registrations.
	 * Expected tables: appointments(appointment_date, status), patients(created_at).
	 * Dates are inclusive YYYY-MM-DD values.
	 *
	 * @return array<string, mixed>
	 */
	public function summary(array $query): array
	{
		try {
			if (!(($this->authorize)('reports.view'))) {
				return ['status' => 403, 'error' => 'Forbidden'];
			}

			$from = $this->parseDate($query['from'] ?? null);
			$to = $this->parseDate($query['to'] ?? null);

			if ($from > $to) {
				return ['status' => 422, 'error' => 'The from date must not be later than the to date.'];
			}

			$days = (int) $from->diff($to)->days + 1;
			if ($days > 367) {
				return ['status' => 422, 'error' => 'Date range must be no longer than 367 days.'];
			}

			$until = $to->modify('+1 day')->format('Y-m-d');
			$statement = $this->db->prepare(
				'SELECT status, COUNT(*) AS total
				 FROM appointments
				 WHERE appointment_date >= :from_date AND appointment_date < :until_date
				 GROUP BY status
				 ORDER BY status ASC'
			);
			$statement->execute([
				':from_date' => $from->format('Y-m-d'),
				':until_date' => $until,
			]);

			$byStatus = [];
			$total = 0;
			foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
				$count = (int) ($row['total'] ?? 0);
				$status = trim((string) ($row['status'] ?? ''));
				$status = $status !== '' ? $status : 'unknown';
				$byStatus[$status] = ($byStatus[$status] ?? 0) + $count;
				$total += $count;
			}

			$statement = $this->db->prepare(
				'SELECT COUNT(*) FROM patients
				 WHERE created_at >= :from_date AND created_at < :until_date'
			);
			$statement->execute([
				':from_date' => $from->format('Y-m-d'),
				':until_date' => $until,
			]);
			$newPatients = (int) $statement->fetchColumn();

			$completed = $this->statusCount($byStatus, ['completed', 'complete', 'done']);
			$cancelled = $this->statusCount($byStatus, ['cancelled', 'canceled']);
			$completionRate = $total > 0 ? round(($completed / $total) * 100, 2) : 0.0;
			$cancellationRate = $total > 0 ? round(($cancelled / $total) * 100, 2) : 0.0;

			return [
				'status' => 200,
				'data' => [
					'period' => ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')],
					'days' => $days,
					'appointments' => [
						'total' => $total,
						'by_status' => $byStatus,
						'per_day' => $days > 0 ? round($total / $days, 2) : 0.0,
					],
					'new_patients' => $newPatients,
					'patient_registrations_per_day' => $days > 0 ? round($newPatients / $days, 2) : 0.0,
					'analytics' => [
						'completion_rate' => $completionRate,
						'cancellation_rate' => $cancellationRate,
					],
				],
			];
		} catch (\InvalidArgumentException $exception) {
			return ['status' => 422, 'error' => $exception->getMessage()];
		} catch (Throwable $exception) {
			error_log('Report generation failed: ' . $exception->getMessage());
			return ['status' => 500, 'error' => 'Unable to generate report.'];
		}
	}

	/** @param array<string, int> $byStatus @param string[] $statuses */
	private function statusCount(array $byStatus, array $statuses): int
	{
		$total = 0;
		foreach ($byStatus as $status => $count) {
			if (in_array(strtolower(trim($status)), $statuses, true)) {
				$total += $count;
			}
		}

		return $total;
	}

	private function parseDate(mixed $value): DateTimeImmutable
	{
		if (!is_string($value)) {
			throw new \InvalidArgumentException('Both from and to dates are required in YYYY-MM-DD format.');
		}

		$date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
		$errors = DateTimeImmutable::getLastErrors();
		if ($date === false
			|| ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
			|| $date->format('Y-m-d') !== $value
		) {
			throw new \InvalidArgumentException('Dates must use the YYYY-MM-DD format.');
		}

		return $date;
	}
}
