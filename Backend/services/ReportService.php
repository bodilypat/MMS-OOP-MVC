<?php
/**
 * OOP MVC Medical Management System
 * Business logic for report management.
 */

require_once __DIR__ . '/../models/Report.php';

class ReportService {
    private object $reportModel;

    public function __construct(?object $reportModel = null) {
        $this->reportModel = $reportModel ?? new Report();
    }

    public function createReport(array $data) {
        $this->validateReportData($data);
        return $this->reportModel->create($data);
    }

    public function getReportById(int $id) {
        $this->validateId($id, 'Report');
        return $this->reportModel->findById($id);
    }

    public function getAllReports() {
        return $this->reportModel->findAll();
    }

    public function updateReport(int $id, array $data) {
        $this->validateId($id, 'Report');
        $this->validateReportData($data);
        return $this->reportModel->update($id, $data);
    }

    public function deleteReport(int $id) {
        $this->validateId($id, 'Report');
        return $this->reportModel->delete($id);
    }

    public function getReportsByPatientId(int $patientId) {
        $this->validateId($patientId, 'Patient');
        return $this->reportModel->findByPatientId($patientId);
    }

    public function getReportsByDoctorId(int $doctorId) {
        $this->validateId($doctorId, 'Doctor');
        return $this->reportModel->findByDoctorId($doctorId);
    }

    public function getReportsByDate(string $date) {
        $this->validateDate($date);
        return $this->reportModel->findByDate($date);
    }

    public function getReportsByStatus(string $status) {
        $status = $this->validateStatus($status);
        return $this->reportModel->findByStatus($status);
    }

    public function getReportsByPatientIdAndStatus(int $patientId, string $status) {
        $this->validateId($patientId, 'Patient');
        $status = $this->validateStatus($status);
        return $this->reportModel->findByPatientIdAndStatus($patientId, $status);
    }

    public function getReportsByDoctorIdAndStatus(int $doctorId, string $status) {
        $this->validateId($doctorId, 'Doctor');
        $status = $this->validateStatus($status);
        return $this->reportModel->findByDoctorIdAndStatus($doctorId, $status);
    }

    public function getReportsByDateAndStatus(string $date, string $status) {
        $this->validateDate($date);
        $status = $this->validateStatus($status);
        return $this->reportModel->findByDateAndStatus($date, $status);
    }

    public function getReportsByPatientIdAndDate(int $patientId, string $date) {
        $this->validateId($patientId, 'Patient');
        $this->validateDate($date);
        return $this->reportModel->findByPatientIdAndDate($patientId, $date);
    }

    public function getReportsByDoctorIdAndDate(int $doctorId, string $date) {
        $this->validateId($doctorId, 'Doctor');
        $this->validateDate($date);
        return $this->reportModel->findByDoctorIdAndDate($doctorId, $date);
    }

    public function getReportsByPatientIdAndDateAndStatus(int $patientId, string $date, string $status) {
        $this->validateId($patientId, 'Patient');
        $this->validateDate($date);
        $status = $this->validateStatus($status);
        return $this->reportModel->findByPatientIdAndDateAndStatus($patientId, $date, $status);
    }

    public function getReportsByDoctorIdAndDateAndStatus(int $doctorId, string $date, string $status) {
        $this->validateId($doctorId, 'Doctor');
        $this->validateDate($date);
        $status = $this->validateStatus($status);
        return $this->reportModel->findByDoctorIdAndDateAndStatus($doctorId, $date, $status);
    }

    private function validateId(int $id, string $entity): void {
        if ($id <= 0) {
            throw new InvalidArgumentException("{$entity} ID must be a positive integer.");
        }
    }

    private function validateDate(string $date): void {
        $date = trim($date);
        if ($date === '') {
            throw new InvalidArgumentException('Date cannot be empty.');
        }

        $parsedDate = DateTime::createFromFormat('Y-m-d', $date);
        if ($parsedDate === false || $parsedDate->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException('Date must use the Y-m-d format.');
        }
    }

    private function validateStatus(string $status): string {
        $status = trim($status);
        if ($status === '') {
            throw new InvalidArgumentException('Status cannot be empty.');
        }

        return $status;
}

    private function validateReportData(array $data): void {
        if ($data === []) {
            throw new InvalidArgumentException('Report data cannot be empty.');
        }

        foreach ($data as $key => $value) {
            if (is_string($key) && trim($key) === '') {
                throw new InvalidArgumentException('Report field names cannot be empty.');
            }
        }
    }
}




