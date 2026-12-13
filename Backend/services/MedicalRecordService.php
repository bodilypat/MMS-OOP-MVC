<?php

declare(strict_types=1);

namespace Backend\Services;

use PDO;
use RuntimeException;
use Throwable;

/** Handles the lifecycle of a patient's medical records. */
final class MedicalRecordService
{
	public function __construct(private PDO $db)
	{
	}

	public function createDraft(int $patientId, int $authorId, string $type, array $content): int
	{
		$this->expectPositiveId($patientId, 'Patient');
		$this->expectPositiveId($authorId, 'Author');

		$type = trim($type);
		if ($type === '') {
			throw new RuntimeException('Record type is required.');
		}

		return $this->transaction(function () use ($patientId, $authorId, $type, $content): int {
			$query = $this->db->prepare(
				'INSERT INTO medical_records (patient_id, author_id, record_type, content, status, created_at, updated_at)
				 VALUES (:patient_id, :author_id, :record_type, :content, :status, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
			);
			$query->execute([
				'patient_id' => $patientId,
				'author_id' => $authorId,
				'record_type' => $type,
				'content' => $this->json($content),
				'status' => 'draft',
			]);

			$id = (int) $this->db->lastInsertId();
			if ($id < 1) {
				throw new RuntimeException('Unable to create the medical record.');
			}

			$this->logEvent($id, $authorId, 'created');
			return $id;
		});
	}

	public function updateDraft(int $recordId, int $actorId, array $content): void
	{
		$this->expectPositiveId($recordId, 'Medical record');
		$this->expectPositiveId($actorId, 'Actor');

		$this->transaction(function () use ($recordId, $actorId, $content): void {
			$record = $this->lockRecord($recordId);
			$this->expectStatus($record, 'draft');

			$query = $this->db->prepare(
				'UPDATE medical_records SET content = :content, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
			);
			$query->execute(['content' => $this->json($content), 'id' => $recordId]);
			$this->logEvent($recordId, $actorId, 'updated');
		});
	}

	public function submitForReview(int $recordId, int $actorId): void
	{
		$this->expectPositiveId($recordId, 'Medical record');
		$this->expectPositiveId($actorId, 'Actor');
		$this->changeStatus($recordId, $actorId, 'draft', 'in_review', 'submitted_for_review');
	}

	public function sign(int $recordId, int $signerId): void
	{
		$this->expectPositiveId($recordId, 'Medical record');
		$this->expectPositiveId($signerId, 'Signer');

		$this->transaction(function () use ($recordId, $signerId): void {
			$record = $this->lockRecord($recordId);
			$this->expectStatus($record, 'in_review');

			$query = $this->db->prepare(
				'UPDATE medical_records SET status = :status, signed_by = :signer,
				 signed_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
			);
			$query->execute(['status' => 'signed', 'signer' => $signerId, 'id' => $recordId]);
			$this->logEvent($recordId, $signerId, 'signed');
		});
	}

	public function requestChanges(int $recordId, int $reviewerId, string $reason): void
	{
		$this->expectPositiveId($recordId, 'Medical record');
		$this->expectPositiveId($reviewerId, 'Reviewer');

		$reason = trim($reason);
		if ($reason === '') {
			throw new RuntimeException('A reason is required when requesting changes.');
		}

		$this->transaction(function () use ($recordId, $reviewerId, $reason): void {
			$record = $this->lockRecord($recordId);
			$this->expectStatus($record, 'in_review');
			$this->setStatus($recordId, 'draft');
			$this->logEvent($recordId, $reviewerId, 'changes_requested', ['reason' => $reason]);
		});
	}

	/** Signed records remain immutable; corrections are created as linked drafts. */
	public function createAmendment(int $recordId, int $authorId, array $content): int
	{
		$this->expectPositiveId($recordId, 'Medical record');
		$this->expectPositiveId($authorId, 'Author');

		return $this->transaction(function () use ($recordId, $authorId, $content): int {
			$original = $this->lockRecord($recordId);
			$this->expectStatus($original, 'signed');

			$query = $this->db->prepare(
				'INSERT INTO medical_records
					(patient_id, author_id, record_type, content, status, parent_record_id, created_at, updated_at)
				 VALUES (:patient_id, :author_id, :record_type, :content, :status, :parent_id, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
			);
			$query->execute([
				'patient_id' => $original['patient_id'],
				'author_id' => $authorId,
				'record_type' => $original['record_type'],
				'content' => $this->json($content),
				'status' => 'draft',
				'parent_id' => $recordId,
			]);

			$amendmentId = (int) $this->db->lastInsertId();
			if ($amendmentId < 1) {
				throw new RuntimeException('Unable to create the amendment.');
			}

			$this->logEvent($amendmentId, $authorId, 'amendment_created', ['parent_record_id' => $recordId]);
			return $amendmentId;
		});
	}

	/** Authorize patient access before calling this method. */
	public function find(int $recordId): ?array
	{
		$this->expectPositiveId($recordId, 'Medical record');


		$query = $this->db->prepare('SELECT * FROM medical_records WHERE id = :id');
		$query->execute(['id' => $recordId]);
		$record = $query->fetch(PDO::FETCH_ASSOC);
		return $record === false ? null : $this->decodeRecord($record);
	}

	/** Authorize access to the patient before calling this method. */
	public function listForPatient(int $patientId, int $limit = 50, int $offset = 0): array
	{
		$this->expectPositiveId($patientId, 'Patient');

		$query = $this->db->prepare(
			'SELECT * FROM medical_records WHERE patient_id = :patient_id
			 ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset'
		);
		$query->bindValue(':patient_id', $patientId, PDO::PARAM_INT);
		$query->bindValue(':limit', max(1, min($limit, 200)), PDO::PARAM_INT);
		$query->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
		$query->execute();

		return array_map(fn (array $row): array => $this->decodeRecord($row), $query->fetchAll(PDO::FETCH_ASSOC));
	}

	private function changeStatus(int $id, int $actorId, string $from, string $to, string $event): void
	{
		$this->transaction(function () use ($id, $actorId, $from, $to, $event): void {
			$record = $this->lockRecord($id);
			$this->expectStatus($record, $from);
			$this->setStatus($id, $to);
			$this->logEvent($id, $actorId, $event);
		});
	}

	private function lockRecord(int $id): array
	{
		$this->expectPositiveId($id, 'Medical record');

		$query = $this->db->prepare('SELECT * FROM medical_records WHERE id = :id FOR UPDATE');
		$query->execute(['id' => $id]);
		$record = $query->fetch(PDO::FETCH_ASSOC);
		if ($record === false) {
			throw new RuntimeException('Medical record not found.');
		}
		return $record;
	}

	private function expectPositiveId(int $id, string $label): void
	{
		if ($id < 1) {
			throw new RuntimeException($label . ' ID must be a positive integer.');
		}
	}

	private function expectStatus(array $record, string $expected): void
	{
		if (!isset($record['status']) || $record['status'] !== $expected) {
			throw new RuntimeException('Action is not valid for the current medical record status.');
		}
	}

	private function setStatus(int $id, string $status): void
	{
		$query = $this->db->prepare(
			'UPDATE medical_records SET status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
		);
		$query->execute(['status' => $status, 'id' => $id]);
	}

	private function logEvent(int $recordId, int $actorId, string $event, array $metadata = []): void
	{
		$query = $this->db->prepare(
			'INSERT INTO medical_record_events (record_id, actor_id, event_type, metadata, created_at)
			 VALUES (:record_id, :actor_id, :event_type, :metadata, CURRENT_TIMESTAMP)'
		);
		$query->execute([
			'record_id' => $recordId,
			'actor_id' => $actorId,
			'event_type' => $event,
			'metadata' => $this->json($metadata),
		]);
	}

	private function json(array $value): string
	{
		return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
	}

	private function decodeRecord(array $record): array
	{
		$record['content'] = json_decode((string) $record['content'], true, 512, JSON_THROW_ON_ERROR);
		return $record;
	}

	private function transaction(callable $operation): mixed
	{
		if ($this->db->inTransaction()) {
			throw new RuntimeException('Medical record transactions must not be nested.');
		}

		$this->db->beginTransaction();
		try {
			$result = $operation();
			$this->db->commit();
			return $result;
		} catch (Throwable $error) {
			if ($this->db->inTransaction()) {
				$this->db->rollBack();
			}
			throw $error;
		}
	}
}
