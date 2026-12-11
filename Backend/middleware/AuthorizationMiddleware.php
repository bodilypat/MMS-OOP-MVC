<!-- 
  * OOP-MVC Medical Management System
  * Authorization middleware.
  * File: Backend/middleware/authorization.php
  -->

<?php
declare(strict_types=1);

/**
 * Require an authenticated user with one of the specified roles.
 * Roles must be set by the authentication layer, never from request data.
 *
 * @param list<string> $allowedRoles
 */
function authorizationMiddleware(array $allowedRoles, callable $next): void
{
	if (session_status() !== PHP_SESSION_ACTIVE
		&& !session_start()) {
		http_response_code(500);
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(['error' => 'Unable to start session']);
		return;
	}

	$user = $_SESSION['user'] ?? null;
	if (!is_array($user)
		|| empty($user['id'])
		|| !isset($user['role'])
		|| !is_string($user['role'])) {
		http_response_code(401);
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(['error' => 'Authentication required']);
		return;
	}

	if ($allowedRoles === []
		|| !in_array($user['role'], $allowedRoles, true)) {
		http_response_code(403);
		header('Content-Type: application/json; charset=utf-8');
		echo json_encode(['error' => 'Forbidden']);
		return;
	}

	$next($user);
}
