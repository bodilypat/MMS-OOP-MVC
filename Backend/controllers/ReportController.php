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
		if (!(($this->authorize)('reports.view'))) {
			return ['status' => 403, 'error' => 'Forbidden'];
		}

		try {
			$from = $this->parseDate($query['from'] ?? null);
			$to = $this->parseDate($query['to'] ?? null);
			if ($from > $to || $from->diff($to)->days > 366) {
				return ['status' => 422, 'error' => 'Date range must be valid and no longer than 367 days.'];
			}

			$until = $to->modify('+1 day')->format('Y-m-d');
			$statement = $this->db->prepare(
				'SELECT status, COUNT(*) AS total
				 FROM appointments
				 WHERE appointment_date >= :from_date AND appointment_date < :until_date
				 GROUP BY status'
			);
			$statement->execute([
				':from_date' => $from->format('Y-m-d'),
				':until_date' => $until,
			]);

			$byStatus = [];
			$total = 0;
			foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
				$count = (int) $row['total'];
				$byStatus[(string) $row['status']] = $count;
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

			return [
				'status' => 200,
				'data' => [
					'period' => ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')],
					'appointments' => ['total' => $total, 'by_status' => $byStatus],
					'new_patients' => (int) $statement->fetchColumn(),
				],
			];
		} catch (\InvalidArgumentException $exception) {
			return ['status' => 422, 'error' => $exception->getMessage()];
		} catch (Throwable $exception) {
			error_log('Report generation failed: ' . $exception->getMessage());
			return ['status' => 500, 'error' => 'Unable to generate report.'];
		}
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
