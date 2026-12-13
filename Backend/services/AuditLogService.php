<?php
/**
 * OOP MVC Medical Management System
 * Business logic for audit log management.
 */

require_once __DIR__ . '/../models/AuditLog.php';

class AuditLogService {
    private object $auditLogModel;

    public function __construct(?object $auditLogModel = null) {
        $this->auditLogModel = $auditLogModel ?? new AuditLog();
    }

    public function createAuditLog(array $data): mixed {
        $this->validateAuditLogData($data);
        return $this->auditLogModel->create($data);
    }

    public function getAuditLogById(int $id): mixed {
        $this->validateId($id, 'AuditLog');
        return $this->auditLogModel->findById($id);
    }

    public function getAllAuditLogs(): array {
        $logs = $this->auditLogModel->findAll();
        return is_array($logs) ? $logs : [];
    }

    public function updateAuditLog(int $id, array $data): mixed {
        $this->validateId($id, 'AuditLog');
        $this->validateAuditLogData($data);
        return $this->auditLogModel->update($id, $data);
    }

    public function deleteAuditLog(int $id): mixed {
        $this->validateId($id, 'AuditLog');
        return $this->auditLogModel->delete($id);
    }

    private function validateId(int $id, string $entity): void {
        if ($id <= 0) {
            throw new InvalidArgumentException("{$entity} ID must be a positive integer.");
        }
    }

    private function validateAuditLogData(array $data): void {
        if ($data === []) {
            throw new InvalidArgumentException('Audit log data cannot be empty.');
        }

        foreach ($data as $key => $value) {
            if (!is_string($key) || trim($key) === '') {
                throw new InvalidArgumentException('Audit log field names must be non-empty strings.');
            }

            if ($value === null) {
                throw new InvalidArgumentException("Audit log field '{$key}' cannot be null.");
            }

            if (is_string($value) && trim($value) === '') {
                throw new InvalidArgumentException("Audit log field '{$key}' cannot be empty.");
            }
        }
    }
}