<?php
declare(strict_types=1);

/**
 * GET /api/patients/search.php
 * Searches for patients using the validated query parameters.
 */

require_once __DIR__ . '/../../helpers/response.php';
require_once __DIR__ . '/../../helpers/validation.php';
require_once __DIR__ . '/../../controllers/PatientController.php';

requireMethod('GET');

try {
    $filters = [];

    foreach ($_GET as $key => $value) {
        if (!is_string($key) || $key === '' || is_array($value)) {
            continue;
        }

        $filters[$key] = trim((string) $value);
    }

    // Accept a shared search term without overriding a more explicit filter.
    if (!isset($filters['q']) && isset($filters['query'])) {
        $filters['q'] = $filters['query'];
    }

    foreach (['page', 'limit', 'per_page'] as $parameter) {
        if (!isset($filters[$parameter]) || $filters[$parameter] === '') {
            continue;
        }

        if (!ctype_digit($filters[$parameter]) || (int) $filters[$parameter] < 1) {
            apiError(400, 'VALIDATION_ERROR', 'Invalid ' . $parameter . ' parameter.');
            return;
        }
    }

    if (isset($filters['limit']) && (int) $filters['limit'] > 100) {
        $filters['limit'] = '100';
    }

    if (isset($filters['per_page']) && (int) $filters['per_page'] > 100) {
        $filters['per_page'] = '100';
    }

    $controllerClass = 'PatientController';
    if (!class_exists($controllerClass)) {
        foreach (get_declared_classes() as $declaredClass) {
            $shortName = substr($declaredClass, strrpos($declaredClass, '\\') + 1);
            if ($shortName === $controllerClass) {
                $controllerClass = $declaredClass;
                break;
            }
        }
    }

    if (!class_exists($controllerClass)) {
        throw new RuntimeException('PatientController is unavailable.');
    }

    $controller = new $controllerClass();
    $controller->search($filters);
} catch (Throwable $e) {
    error_log('[patients.search] ' . $e->getMessage());
    apiError(500, 'INTERNAL_ERROR', 'Unable to search for patients.');
}
