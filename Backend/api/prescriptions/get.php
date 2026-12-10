<?php
/**
 * OOP-MVC Medical Management System
 * Backend/api/prescriptions/get.php
 * Returns prescriptions belonging to the authenticated user.
 */

declare(strict_types=1);

/**
 * GET /api/prescriptions/get.php
 * Returns prescriptions belonging to the authenticated user.
 * Configure DB_DSN, DB_USER, and DB_PASSWORD in the server environment.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    respond(405, ['error' => 'Method not allowed']);
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'use_strict_mode' => true,
    ]);
}

$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
if ($userId === false) {
    respond(401, ['error' => 'Authentication required']);
}

function parsePositiveInteger(string $name, int $default, int $minimum, int $maximum): int
{
    if (!array_key_exists($name, $_GET) || $_GET[$name] === '') {
        return $default;
    }

    $value = filter_var($_GET[$name], FILTER_VALIDATE_INT);
    if ($value === false) {
        respond(400, ['error' => "Invalid {$name} parameter"]);
    }

    if ($value < $minimum || $value > $maximum) {
        respond(400, ['error' => "{$name} must be between {$minimum} and {$maximum}"]);
    }

    return $value;
}

$limit = parsePositiveInteger('limit', 50, 1, 100);
$offset = parsePositiveInteger('offset', 0, 0, PHP_INT_MAX);

try {
    $dsn = getenv('DB_DSN');
    if (!$dsn) {
        throw new RuntimeException('Database configuration is missing');
    }

    $pdo = new PDO($dsn, getenv('DB_USER') ?: '', getenv('DB_PASSWORD') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $countStatement = $pdo->prepare('SELECT COUNT(*) FROM prescriptions WHERE user_id = :user_id');
    $countStatement->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $countStatement->execute();
    $total = (int) $countStatement->fetchColumn();

    $query = <<<'SQL'
        SELECT id, medication_name, dosage, frequency, start_date, end_date, instructions, created_at
        FROM prescriptions
        WHERE user_id = :user_id
        ORDER BY created_at DESC, id DESC
        LIMIT :limit OFFSET :offset
        SQL;
    $statement = $pdo->prepare($query);
    $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
    $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
    $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
    $statement->execute();

    respond(200, [
        'data' => $statement->fetchAll(),
        'pagination' => [
            'limit' => $limit,
            'offset' => $offset,
            'total' => $total,
        ],
    ]);
} catch (Throwable $exception) {
    error_log('Unable to fetch prescriptions: ' . $exception->getMessage());
    respond(500, ['error' => 'Unable to retrieve prescriptions']);
}