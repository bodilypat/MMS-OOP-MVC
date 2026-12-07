<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

function requireRoles(array $allowedRoles, array $user): void
{
    if (!in_array($user['role'], $allowedRoles, true)) {
        apiError(
            403,
            'FORBIDDEN',
            'You do not have permission to perform this operation.'
        );
    }
}