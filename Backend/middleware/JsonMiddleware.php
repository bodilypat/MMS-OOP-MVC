<!-- 
  OOP-MVC Medical Management System
  File:Backend/middleware/JsonMiddleware.php
  JSON request middleware.
-->

<?php
/**
 * OOP-MVC Medical Management System
 * JSON request middleware.
 */
declare(strict_types=1);

if (!function_exists('json_middleware')) {
    function json_middleware(): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }

        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (stripos(trim(explode(';', $contentType)[0]), 'application/json') !== 0
            && stripos(trim(explode(';', $contentType)[0]), 'application/*+json') !== 0
        ) {
            return;
        }

        $rawInput = file_get_contents('php://input');
        if ($rawInput === false) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Unable to read request body']);
            exit;
        }

        if (trim($rawInput) === '') {
            return;
        }

        $data = json_decode($rawInput, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'Invalid JSON']);
            exit;
        }

        if (is_array($data)) {
            $_POST = array_replace($_POST, $data);
        }
    }
}

json_middleware();

