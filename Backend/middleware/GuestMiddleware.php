<!-- 
  OOP-MVC Medical Management System
  Guest middleware.
  File:Backend/middleware/GuestMiddleware.php
-->
  
<?php

declare(strict_types=1);

/**
 * Restricts access to guest users.
 * Authenticated users receive a JSON 403 response.
 */
function guest_middleware(): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }

    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (isset($_SESSION['user_id'])) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');

        echo json_encode(
            ['error' => 'Forbidden'],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
        exit;
    }
}

guest_middleware();


