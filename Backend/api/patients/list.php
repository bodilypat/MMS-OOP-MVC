<!-- 
  list.php
  This file handles the API request to list all patients.
-->

<?php

declare(strict_types=1);

require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/validation.php';
require_once __DIR__ . '/../../controllers/PatientController.php';

if (!function_exists('requireMethod')) {
  function requireMethod(string $method): void {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== $method) {
      if (function_exists('apiError')) {
        apiError(405, 'METHOD_NOT_ALLOWED', 'Method not allowed.', ['Allow' => $method]);
      }
      http_response_code(405);
      header('Allow: ' . $method);
      echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
      exit;
    }
  }
}

if (!function_exists('apiError')) {
  function apiError(int $status, string $code, string $message, array $headers = []): never {
    http_response_code($status);
    header('Content-Type: application/json');
    foreach ($headers as $name => $value) {
      header($name . ': ' . $value);
    }
    echo json_encode([
      'status' => 'error',
      'code' => $code,
      'message' => $message,
    ]);
    exit;
  }
}

requireMethod('GET');

try {
  $controllerClass = 'PatientController';
  (new $controllerClass())->index();
} catch (Throwable $e) {
  error_log('[patients.list] ' . $e->getMessage());

  apiError(500, 'INTERNAL_ERROR', 'Unable to load patients.');
}
