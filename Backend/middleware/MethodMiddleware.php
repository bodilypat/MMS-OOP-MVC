<!-- 
  OOP-MVC Medical Management System
  HTTP method middleware.
  File:Backend/middleware/MethodMiddleware.php
-->
  
<?php
declare(strict_types=1);

/**
 * Restrict an HTTP endpoint to one or more request methods.
 */
function method_middleware(string ...$allowedMethods): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }

    $requestMethod = strtoupper($_SERVER['REQUEST_METHOD'] ?? '');
    $allowedMethods = array_map(
        static fn(string $method): string => strtoupper(trim($method)),
        $allowedMethods
    );

    if (!in_array($requestMethod, $allowedMethods, true)) {
        http_response_code(405);
        header('Content-Type: application/json; charset=utf-8');
        header('Allow: ' . implode(', ', $allowedMethods));
        echo json_encode(['error' => 'Method Not Allowed'], JSON_UNESCAPED_SLASHES);
        exit;
    }
}

method_middleware('POST');

