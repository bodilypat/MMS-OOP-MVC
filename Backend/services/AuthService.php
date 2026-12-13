<!-- 
	OOP-MVC Medical Management System (MMS)
	service for handling user login, password verification, and logout.
	services/AuthService.php
-->
<?php
declare(strict_types=1);

/**
 * Authentication helpers for a medical management application.
 * Expected table: users(id, email, password_hash, is_active).
 */
final class AuthService
{
	public function __construct(private PDO $db)
	{
		$this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$this->db->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
	}

	/** Authenticate a user and establish a session. Returns a safe user record or null. */
	public function login(string $email, string $password): ?array
	{
		$email = strtolower(trim($email));
		if ($email === '' || $password === '') {
			return null;
		}

		$stmt = $this->db->prepare(
			'SELECT id, email, password_hash, is_active FROM users WHERE email = :email LIMIT 1'
		);
		$stmt->execute(['email' => $email]);
		$user = $stmt->fetch(PDO::FETCH_ASSOC);

		// Do not reveal whether an account exists or is inactive.
		$authenticated = $user
			&& (bool) $user['is_active']
			&& is_string($user['password_hash'])
			&& password_verify($password, $user['password_hash']);

		if (!$authenticated) {
			return null;
		}

		if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
			return null;
		}
		if (!session_regenerate_id(true)) {
			return null;
		}

		$_SESSION = [];
		$_SESSION['user_id'] = (int) $user['id'];
		$_SESSION['authenticated_at'] = time();

		// Upgrade hashes when PHP's configured password algorithm changes.
		if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
			$newHash = password_hash($password, PASSWORD_DEFAULT);
			$update = $this->db->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
			$update->execute(['hash' => $newHash, 'id' => (int) $user['id']]);
		}

		return ['id' => (int) $user['id'], 'email' => $user['email']];
	}

	/** Verify a user's current password before sensitive actions. */
	public function verifyPassword(int $userId, string $password): bool
	{
		if ($userId <= 0 || $password === '') {
			return false;
		}

		$stmt = $this->db->prepare(
			'SELECT password_hash FROM users WHERE id = :id AND is_active = 1 LIMIT 1'
		);
		$stmt->execute(['id' => $userId]);
		$hash = $stmt->fetchColumn();

		return is_string($hash) && password_verify($password, $hash);
	}

	/** Clear authentication state and invalidate the current session. */
	public function logout(): void
	{
		if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
			return;
		}

		$_SESSION = [];
		if (filter_var(ini_get('session.use_cookies'), FILTER_VALIDATE_BOOLEAN)) {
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
	}
}
