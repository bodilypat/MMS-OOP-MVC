<!-- 
  OOP-MVC Medical Management System
  Dashboard controller.
  File:Backend/controllers/DashboardController.php
-->

<?php
// OOP-MVC Medical Management System
// Dashboard controller.
declare(strict_types=1);

final class DashboardController
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function index(): void
    {
        $data = [
            'user_count' => $this->countTable('users'),
            'patient_count' => $this->countTable('patients'),
            'doctor_count' => $this->countTable('doctors'),
            'appointment_count' => $this->countTable('appointments'),
            'pending_appointment_count' => $this->countAppointmentsByStatus('pending'),
            'recent_activities' => $this->getRecentActivities(),
        ];

        $this->respond(200, $data);
    }

    private function tableExists(string $table): bool
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
            return false;
        }

        try {
            $this->db->query("SELECT 1 FROM `{$table}` LIMIT 1");
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function countTable(string $table): int
    {
        if (!$this->tableExists($table)) {
            return 0;
        }

        try {
            $statement = $this->db->query("SELECT COUNT(*) FROM `{$table}`");
            return (int) $statement->fetchColumn();
        } catch (Throwable) {
            return 0;
        }
    }

    private function countAppointmentsByStatus(string $status): int
    {
        if (!$this->tableExists('appointments')) {
            return 0;
        }

        $columns = $this->getTableColumns('appointments');
        $statusColumn = $this->firstExistingColumn($columns, ['status', 'appointment_status']);
        if ($statusColumn === null) {
            return 0;
        }

        try {
            $statement = $this->db->prepare(
                "SELECT COUNT(*) FROM `appointments` WHERE `{$statusColumn}` = :status"
            );
            $statement->execute(['status' => $status]);
            return (int) $statement->fetchColumn();
        } catch (Throwable) {
            return 0;
        }
    }

    private function getRecentActivities(): array
    {
        foreach (['appointments', 'users'] as $table) {
            if (!$this->tableExists($table)) {
                continue;
            }

            $columns = $this->getTableColumns($table);
            $dateColumn = $this->firstExistingColumn(
                $columns,
                ['created_at', 'updated_at', 'appointment_date', 'date']
            );

            if ($dateColumn === null) {
                continue;
            }

            try {
                $statement = $this->db->query(
                    "SELECT * FROM `{$table}` ORDER BY `{$dateColumn}` DESC LIMIT 5"
                );
                $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

                if ($table === 'appointments') {
                    return $this->formatAppointmentActivities($rows);
                }

                return $this->formatUserActivities($rows);
            } catch (Throwable) {
                continue;
            }
        }

        return [];
    }

    private function getTableColumns(string $table): array
    {
        try {
            $statement = $this->db->query("SELECT * FROM `{$table}` LIMIT 1");
            $row = $statement->fetch(PDO::FETCH_ASSOC);
            return $row === false ? [] : array_keys($row);
        } catch (Throwable) {
            return [];
        }
    }

    private function firstExistingColumn(array $columns, array $candidates): ?string
    {
        foreach ($candidates as $candidate) {
            if (in_array($candidate, $columns, true)) {
                return $candidate;
            }
        }

        return null;
    }

    private function formatAppointmentActivities(array $rows): array
    {
        $activities = [];

        foreach ($rows as $row) {
            $status = $row['status'] ?? $row['appointment_status'] ?? 'scheduled';
            $date = $row['created_at']
                ?? $row['appointment_date']
                ?? $row['updated_at']
                ?? $row['date']
                ?? null;

            $activities[] = [
                'type' => 'appointment',
                'title' => 'Appointment ' . ucfirst((string) $status),
                'description' => isset($row['patient_id'])
                    ? 'Patient ID: ' . $row['patient_id']
                    : 'Appointment ID: ' . ($row['id'] ?? 'N/A'),
                'created_at' => $date,
            ];
        }

        return $activities;
    }

    private function formatUserActivities(array $rows): array
    {
        $activities = [];

        foreach ($rows as $row) {
            $name = $row['name']
                ?? $row['full_name']
                ?? $row['username']
                ?? $row['email']
                ?? 'User';

            $activities[] = [
                'type' => 'user',
                'title' => 'New user: ' . $name,
                'description' => isset($row['role']) ? 'Role: ' . $row['role'] : 'User account activity',
                'created_at' => $row['created_at'] ?? $row['updated_at'] ?? null,
            ];
        }

        return $activities;
    }

    private function respond(int $status, array $data): void
    {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }
}
