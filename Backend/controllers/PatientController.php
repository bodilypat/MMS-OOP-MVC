<!-- 
  OOP-MVC Medical Management System
  Patient controller.
  File:Backend/controllers/PatientController.php
-->

<?php
declare(strict_types=1);

/**
 * Patient CRUD controller. Supply a PDO connection configured for the
 * application's patients table and protect routes with authentication and
 * patient-record authorization middleware.
 */
final class PatientController
{
    private const FIELDS = [
        'first_name', 'last_name', 'date_of_birth', 'gender', 'phone', 'email',
        'address', 'emergency_contact_name', 'emergency_contact_phone', 'medical_history',
    ];

    public function __construct(private PDO $db)
    {
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    }

    public function index(): void
    {
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = min(100, max(1, (int) ($_GET['limit'] ?? 25)));
        $search = trim((string) ($_GET['search'] ?? ''));

        try {
            $sql = 'SELECT * FROM patients';
            if ($search !== '') {
                $sql .= ' WHERE first_name LIKE :search OR last_name LIKE :search OR email LIKE :search OR phone LIKE :search';
            }
            $sql .= ' ORDER BY id DESC LIMIT :limit OFFSET :offset';
            $stmt = $this->db->prepare($sql);
            if ($search !== '') {
                $stmt->bindValue(':search', '%' . $search . '%', PDO::PARAM_STR);
            }
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', ($page - 1) * $limit, PDO::PARAM_INT);
            $stmt->execute();
            $this->respond(200, ['data' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'page' => $page, 'limit' => $limit]);
        } catch (Throwable) {
            $this->serverError();
        }
    }

    public function show(int $id): void
    {
        if ($id < 1) {
            $this->respond(400, ['error' => 'Invalid patient ID.']);
        }
        try {
            $stmt = $this->db->prepare('SELECT * FROM patients WHERE id = :id');
            $stmt->execute(['id' => $id]);
            $patient = $stmt->fetch(PDO::FETCH_ASSOC);
            $patient ? $this->respond(200, ['data' => $patient]) : $this->respond(404, ['error' => 'Patient not found.']);
        } catch (Throwable) {
            $this->serverError();
        }
    }

    public function store(): void
    {
        $data = $this->validatedInput(false);
        try {
            $fields = array_keys($data);
            $sql = 'INSERT INTO patients (' . implode(', ', $fields) . ') VALUES (:' . implode(', :', $fields) . ')';
            $stmt = $this->db->prepare($sql);
            $stmt->execute($data);
            $this->respond(201, ['data' => ['id' => (int) $this->db->lastInsertId()] + $data]);
        } catch (Throwable) {
            $this->serverError();
        }
    }

    public function update(int $id): void
    {
        if ($id < 1) {
            $this->respond(400, ['error' => 'Invalid patient ID.']);
        }
        $data = $this->validatedInput(true);
        if ($data === []) {
            $this->respond(400, ['error' => 'Provide at least one patient field to update.']);
        }
        try {
            $assignments = implode(', ', array_map(static fn(string $field): string => "$field = :$field", array_keys($data)));
            $data['id'] = $id;
            $stmt = $this->db->prepare("UPDATE patients SET $assignments WHERE id = :id");
            $stmt->execute($data);
            if ($stmt->rowCount() === 0 && !$this->exists($id)) {
                $this->respond(404, ['error' => 'Patient not found.']);
            }
            $this->respond(200, ['message' => 'Patient updated successfully.']);
        } catch (Throwable) {
            $this->serverError();
        }
    }

    public function destroy(int $id): void
    {
        if ($id < 1) {
            $this->respond(400, ['error' => 'Invalid patient ID.']);
        }
        try {
            $stmt = $this->db->prepare('DELETE FROM patients WHERE id = :id');
            $stmt->execute(['id' => $id]);
            if ($stmt->rowCount() === 0) {
                $this->respond(404, ['error' => 'Patient not found.']);
            }
            $this->respond(200, ['message' => 'Patient deleted successfully.']);
        } catch (Throwable) {
            $this->serverError();
        }
    }

    private function validatedInput(bool $partial): array
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (stripos($contentType, 'application/json') !== false) {
            $input = json_decode(file_get_contents('php://input') ?: '', true);
            if (!is_array($input)) {
                $this->respond(400, ['error' => 'Request body must be a valid JSON object.']);
            }
        } else {
            $input = $_POST;
        }

        $unknown = array_diff(array_keys($input), self::FIELDS);
        if ($unknown !== []) {
            $this->respond(422, ['error' => 'Unsupported patient field.']);
        }
        $data = [];
        foreach (self::FIELDS as $field) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            if (!is_string($input[$field]) && $input[$field] !== null) {
                $this->respond(422, ['error' => "$field must be a string or null."]);
            }
            $value = $input[$field] === null ? null : trim($input[$field]);
            $data[$field] = $value === '' ? null : $value;
        }
        if (!$partial) {
            foreach (['first_name', 'last_name', 'date_of_birth'] as $required) {
                if (empty($data[$required])) {
                    $this->respond(422, ['error' => "$required is required."]);
                }
            }
        }
        if (isset($data['email']) && $data['email'] !== null && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $this->respond(422, ['error' => 'email must be valid.']);
        }
        if (isset($data['date_of_birth']) && $data['date_of_birth'] !== null) {
            $date = DateTime::createFromFormat('!Y-m-d', $data['date_of_birth']);
            if (!$date || $date->format('Y-m-d') !== $data['date_of_birth']) {
                $this->respond(422, ['error' => 'date_of_birth must use YYYY-MM-DD format.']);
            }
        }
        return $data;
    }

    private function exists(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM patients WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return (bool) $stmt->fetchColumn();
    }

    private function serverError(): void
    {
        $this->respond(500, ['error' => 'An unexpected server error occurred.']);
    }

    private function respond(int $status, array $body): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}