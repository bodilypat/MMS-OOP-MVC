<?php
declare(strict_types=1);

/**
 * Patients report endpoint (GET).
 * Requires an authenticated session with an admin, doctor, or clinician role. * 
 * Supports from/to (YYYY-MM-DD), gender, search, page, and limit filters.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');

function respond(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function queryString(string $key): ?string
{
    $value = $_GET[$key] ?? null;
    if (!is_string($value)) {
        return null;
    }

    $value = trim($value);
    return $value === '' ? null : $value;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    respond(405, ['error' => 'Method not allowed']);
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$role = strtolower(trim((string) ($_SESSION['role'] ?? '')));
if (empty($_SESSION['user_id']) || !in_array($role, ['admin', 'doctor', 'clinician'], true)) {
    respond(403, ['error' => 'Access denied']);
}

try {
    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $port = getenv('DB_PORT') ?: '3306';
    $database = getenv('DB_NAME');
    $username = getenv('DB_USER');
    $password = getenv('DB_PASSWORD');

    if (!$database || $username === false || $username === '' || $password === false) {
        throw new RuntimeException('Database configuration is incomplete');
    }

    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

    $conditions = [];
    $params = [];
    $dateFilters = [];

    foreach (['from', 'to'] as $key) {
        $input = queryString($key);
        if ($input === null) {
            continue;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $input);
        $errors = DateTimeImmutable::getLastErrors();
        if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) || $date->format('Y-m-d') !== $input) {
            respond(400, ['error' => "Invalid {$key} date; use YYYY-MM-DD"]);
        }

        $dateFilters[$key] = $date;
        if ($key === 'from') {
            $params[':date_from'] = $date->format('Y-m-d');
            $conditions[] = 'created_at >= :date_from';
        } else {
            $params[':date_to'] = $date->modify('+1 day')->format('Y-m-d');
            $conditions[] = 'created_at < :date_to';
        }
    }

    if (isset($dateFilters['from'], $dateFilters['to']) && $dateFilters['from'] > $dateFilters['to']) {
        respond(400, ['error' => 'The from date must be before or equal to the to date']);
    }

    $gender = queryString('gender');
    if ($gender !== null) {
        if (mb_strlen($gender) > 32) {
            respond(400, ['error' => 'Gender filter is too long']);
        }
        $params[':gender'] = $gender;
        $conditions[] = 'gender = :gender';
    }

    $search = queryString('search');
    if ($search !== null) {
        if (mb_strlen($search) > 100) {
            respond(400, ['error' => 'Search term is too long']);
        }

        $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
        $params[':first_name'] = '%' . $escapedSearch . '%';
        $params[':last_name'] = '%' . $escapedSearch . '%';
        $conditions[] = '(first_name LIKE :first_name ESCAPE \'\\\\\' OR last_name LIKE :last_name ESCAPE \'\\\\\')';
    }

    $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';

    $pageValue = filter_var(queryString('page') ?? '1', FILTER_VALIDATE_INT);
    $limitValue = filter_var(queryString('limit') ?? '25', FILTER_VALIDATE_INT);
    $page = $pageValue === false || $pageValue < 1 ? 1 : min($pageValue, 1000000);
    $limit = $limitValue === false ? 25 : max(1, min(100, $limitValue));
    $offset = ($page - 1) * $limit;

    $count = $pdo->prepare("SELECT COUNT(*) FROM patients{$where}");
    $count->execute($params);
    $total = (int) $count->fetchColumn();

    $pages = $total === 0 ? 0 : (int) ceil($total / $limit);
    if ($pages > 0 && $page > $pages) {
        $page = $pages;
        $offset = ($page - 1) * $limit;
    }

    $report = $pdo->prepare(
        "SELECT id, first_name, last_name, date_of_birth, gender, created_at
         FROM patients{$where} ORDER BY created_at DESC, id DESC LIMIT :limit OFFSET :offset"
    );

    foreach ($params as $placeholder => $value) {
        $report->bindValue($placeholder, $value, PDO::PARAM_STR);
    }
    $report->bindValue(':limit', $limit, PDO::PARAM_INT);
    $report->bindValue(':offset', $offset, PDO::PARAM_INT);
    $report->execute();

    respond(200, [
        'data' => $report->fetchAll(),
        'summary' => ['total' => $total],
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'pages' => $pages,
        ],
    ]);
} catch (Throwable $exception) {
    error_log('Patients report failed: ' . $exception->getMessage());
    respond(500, ['error' => 'Unable to generate patient report']);
}
