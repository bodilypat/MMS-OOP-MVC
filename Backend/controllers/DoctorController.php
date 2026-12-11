<!-- 
  OOP-MVC Medical Management System
  Doctor controller.
  File:Backend/controllers/DoctorController.php
-->
  
<?php
declare(strict_types=1);

/**
 * Doctor management API controller.
 *
 * Expects a PDO connection and a `doctors` table with columns:
 * id, name, specialty, license_number, phone, email, status, created_at, updated_at.
 */
final class DoctorController
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /** GET /doctors */
    public function index(): void
    {
        $limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT);
        $limit = max(1, min($limit ?: 50, 100));
        $offset = filter_input(INPUT_GET, 'offset', FILTER_VALIDATE_INT);
        $offset = max(0, $offset ?: 0);
        $status = filter_input(INPUT_GET, 'status', FILTER_UNSAFE_RAW);
        $specialty = trim((string) filter_input(INPUT_GET, 'specialty', FILTER_UNSAFE_RAW));

        if ($status !== null && $status !== '' && !in_array($status, ['active', 'inactive'], true)) {
            $this->respond(['error' => 'Status must be active or inactive'], 422);
            return;
        }

        $conditions = [];
        $parameters = [];
        if ($status !== null && $status !== '') {
            $conditions[] = 'status = :status';
            $parameters['status'] = $status;
        }
        if ($specialty !== '') {
            $conditions[] = 'specialty = :specialty';
            $parameters['specialty'] = $specialty;
        }
        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);

        $statement = $this->db->prepare(
            'SELECT id, name, specialty, license_number, phone, email, status, created_at, updated_at
             FROM doctors' . $where . ' ORDER BY name ASC LIMIT :limit OFFSET :offset'
        );
        foreach ($parameters as $name => $value) {
            $statement->bindValue(':' . $name, $value, PDO::PARAM_STR);
        }
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        $this->respond(['data' => $statement->fetchAll(PDO::FETCH_ASSOC)]);
    }

    /** GET /doctors/available — list active doctors, optionally filtered by specialty. */
    public function available(): void
    {
        $limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT);
        $limit = max(1, min($limit ?: 50, 100));
        $specialty = trim((string) filter_input(INPUT_GET, 'specialty', FILTER_UNSAFE_RAW));

        $sql = 'SELECT id, name, specialty, phone, email
                FROM doctors WHERE status = :status';
        if ($specialty !== '') {
            $sql .= ' AND specialty = :specialty';
        }
        $sql .= ' ORDER BY name ASC LIMIT :limit';

        $statement = $this->db->prepare($sql);
        $statement->bindValue(':status', 'active', PDO::PARAM_STR);
        if ($specialty !== '') {
            $statement->bindValue(':specialty', $specialty, PDO::PARAM_STR);
        }
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        $this->respond(['data' => $statement->fetchAll(PDO::FETCH_ASSOC)]);
    }

    /** GET /doctors/{id} */
    public function show(int $id): void
    {
        $doctor = $this->findDoctor($id);
        if ($doctor === null) {
            $this->respond(['error' => 'Doctor not found'], 404);
            return;
        }

        $this->respond(['data' => $doctor]);
    }

    /** POST /doctors */
    public function store(): void
    {
        $input = $this->readJson();
        $data = $this->validate($input);
        if (isset($data['error'])) {
            $this->respond(['error' => $data['error']], 422);
            return;
        }

        try {
            $statement = $this->db->prepare(
                'INSERT INTO doctors (name, specialty, license_number, phone, email, status, created_at, updated_at)
                 VALUES (:name, :specialty, :license_number, :phone, :email, :status, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
            );
            $statement->execute($data);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                $this->respond(['error' => 'A doctor with that license number or email already exists'], 409);
                return;
            }
            throw $exception;
        }

        $this->respond(['data' => $this->findDoctor((int) $this->db->lastInsertId())], 201);
    }

    /** PUT /doctors/{id} */
    public function update(int $id): void
    {
        if ($this->findDoctor($id) === null) {
            $this->respond(['error' => 'Doctor not found'], 404);
            return;
        }

        $input = $this->readJson();
        $data = $this->validate($input);
        if (isset($data['error'])) {
            $this->respond(['error' => $data['error']], 422);
            return;
        }

        $data['id'] = $id;
        try {
            $statement = $this->db->prepare(
                'UPDATE doctors SET name = :name, specialty = :specialty, license_number = :license_number,
                 phone = :phone, email = :email, status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
            );
            $statement->execute($data);
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                $this->respond(['error' => 'A doctor with that license number or email already exists'], 409);
                return;
            }
            throw $exception;
        }

        $this->respond(['data' => $this->findDoctor($id)]);
    }

    /** DELETE /doctors/{id} — deactivate rather than erase the medical directory record. */
    public function destroy(int $id): void
    {
        if ($this->findDoctor($id) === null) {
            $this->respond(['error' => 'Doctor not found'], 404);
            return;
        }

        $statement = $this->db->prepare(
            "UPDATE doctors SET status = 'inactive', updated_at = CURRENT_TIMESTAMP WHERE id = :id"
        );
        $statement->execute(['id' => $id]);
        $this->respond(['message' => 'Doctor deactivated']);
    }

    private function findDoctor(int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, name, specialty, license_number, phone, email, status, created_at, updated_at
             FROM doctors WHERE id = :id'
        );
        $statement->execute(['id' => $id]);
        $doctor = $statement->fetch(PDO::FETCH_ASSOC);

        return $doctor === false ? null : $doctor;
    }

    /** @return array<string, mixed> */
    private function readJson(): array
    {
        $decoded = json_decode((string) file_get_contents('php://input'), true);
        return is_array($decoded) ? $decoded : [];
    }

    /** @return array<string, mixed> */
    private function validate(array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $specialty = trim((string) ($input['specialty'] ?? ''));
        $license = trim((string) ($input['license_number'] ?? ''));
        $phone = trim((string) ($input['phone'] ?? ''));
        $email = trim((string) ($input['email'] ?? ''));
        $status = trim((string) ($input['status'] ?? 'active'));

        if ($name === '' || strlen($name) > 150 || $specialty === '' || strlen($specialty) > 120) {
            return ['error' => 'Name and specialty are required and must be within their length limits'];
        }
        if ($license === '' || strlen($license) > 80) {
            return ['error' => 'A valid license number is required'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            return ['error' => 'A valid email address is required'];
        }
        if (!in_array($status, ['active', 'inactive'], true)) {
            return ['error' => 'Status must be active or inactive'];
        }
        if (strlen($phone) > 40) {
            return ['error' => 'Phone number must be 40 characters or fewer'];
        }

        return [
            'name' => $name,
            'specialty' => $specialty,
            'license_number' => $license,
            'phone' => $phone !== '' ? $phone : null,
            'email' => $email,
            'status' => $status,
        ];
    }

    private function respond(array $body, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}