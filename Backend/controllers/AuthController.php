<?php
declare(strict_types=1);

/**
 * Session-based authentication endpoints for a medical management system.
 * Expected users columns: id, name, email, password_hash, role.
 */
final class AuthController
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;

        if (session_status() !== PHP_SESSION_ACTIVE) {
            if (!headers_sent()) {
                session_set_cookie_params([
                    'httponly' => true,
                    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                    'samesite' => 'Lax',
                ]);
            }
            session_start();
        }
    }

    public function register(): void
    {
        $input = $this->input();
        $name = trim((string) ($input['name'] ?? ''));
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $password = (string) ($input['password'] ?? '');

        if ($name === '' || strlen($name) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($email) > 254 || strlen($password) < 12 || strlen($password) > 4096) {
            $this->respond(422, ['error' => 'Provide a valid name, email, and password (at least 12 characters).']);
        }

        $exists = $this->db->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $exists->execute(['email' => $email]);
        if ($exists->fetchColumn()) {
            $this->respond(409, ['error' => 'An account with that email already exists.']);
        }

        $statement = $this->db->prepare(
            'INSERT INTO users (name, email, password_hash, role) VALUES (:name, :email, :password_hash, :role)'
        );
        $statement->execute([
            'name' => $name,
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'role' => 'patient', // Privileged roles must be assigned by an administrator.
        ]);

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $this->db->lastInsertId();
        $this->respond(201, ['user' => $this->currentUser()]);
    }

    public function login(): void
    {
        $input = $this->input();
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $password = (string) ($input['password'] ?? '');

        $statement = $this->db->prepare(
            'SELECT id, name, email, password_hash, role FROM users WHERE email = :email LIMIT 1'
        );
        $statement->execute(['email' => $email]);
        $user = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $this->respond(401, ['error' => 'Invalid email or password.']);
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = (int) $user['id'];
        unset($user['password_hash']);
        $this->respond(200, ['user' => $user]);
    }

    public function me(): void
    {
        $user = $this->currentUser();
        if ($user === null) {
            $this->respond(401, ['error' => 'Authentication required.']);
        }
        $this->respond(200, ['user' => $user]);
    }

    public function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
        $this->respond(200, ['message' => 'Logged out.']);
    }

    private function currentUser(): ?array
    {
        if (empty($_SESSION['user_id'])) {
            return null;
        }

        $statement = $this->db->prepare('SELECT id, name, email, role FROM users WHERE id = :id LIMIT 1');
        $statement->execute(['id' => (int) $_SESSION['user_id']]);
        $user = $statement->fetch(PDO::FETCH_ASSOC);

        return $user ?: null;
    }

    private function input(): array
    {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw ?: '', true);
        return is_array($data) ? $data : $_POST;
    }

    private function respond(int $status, array $data): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}