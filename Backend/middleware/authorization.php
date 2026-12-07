<?php
declare(strict_types=1);

/**
 * Require an authenticated user and one of the specified roles.
 * The authentication layer must set $_SESSION['user'] after validating
 * credentials; role values must never come from request parameters.
 *
 * @param list<string> $allowedRoles
 */
function authorizationMiddleware(array $allowedRoles, callable $next): void
{
	if (session_status() !== PHP_SESSION_ACTIVE) {
		session_start();
	}

	$user = $_SESSION['user'] ?? null;
	if (!is_array($user) || !isset($user['id'], $user['role'])) {
		http_response_code(401);
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(['error' => 'Authentication required']);
		return;
	}

	if (!in_array($user['role'], $allowedRoles, true)) {
		http_response_code(403);
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(['error' => 'Forbidden']);
		return;
	}

	$next($user);
}
