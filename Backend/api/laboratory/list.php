<?php
declare(strict_types=1);

/**
 * GET /api/laboratory/list.php
 * Lists laboratory tests. Expected columns: id, patient_id, test_name,
 * result, status, ordered_at, created_at in `laboratory_tests`.
 */
header('Content-Type: application/json; charset=utf-8');

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    respond(405, ['error' => 'Method not allowed']);
}

// The application should initialize this session during sign-in.
session_start();
if (empty($_SESSION['user_id'])) {
    respond(401, ['error' => 'Authentication required']);
}

$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
$limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 25;
$limit = min($limit, 100);
$offset = ($page - 1) * $limit;
$search = trim((string) ($_GET['search'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));

try {
    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $database = getenv('DB_NAME') ?: '';
    $username = getenv('DB_USER') ?: '';
    $password = getenv('DB_PASSWORD') ?: '';
    if ($database === '' || $username === '') {
        throw new RuntimeException('Database configuration is missing');
    }

    $pdo = new PDO(
        "mysql:host={$host};dbname={$database};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    $conditions = [];
    $params = [];
    if ($search !== '') {
        $conditions[] = '(test_name LIKE :search OR CAST(patient_id AS CHAR) = :patient_id)';
        $params['search'] = '%' . $search . '%';
        $params['patient_id'] = $search;
    }
    if ($status !== '') {
        $conditions[] = 'status = :status';
        $params['status'] = $status;
    }
    $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';

    $count = $pdo->prepare("SELECT COUNT(*) FROM laboratory_tests {$where}");
    $count->execute($params);
    $total = (int) $count->fetchColumn();

    $query = $pdo->prepare(
        "SELECT id, patient_id, test_name, result, status, ordered_at, created_at
         FROM laboratory_tests {$where}
         ORDER BY ordered_at DESC, id DESC
         LIMIT :limit OFFSET :offset"
    );
    foreach ($params as $key => $value) {
        $query->bindValue(':' . $key, $value, PDO::PARAM_STR);
    }
    $query->bindValue(':limit', $limit, PDO::PARAM_INT);
    $query->bindValue(':offset', $offset, PDO::PARAM_INT);
    $query->execute();

    respond(200, [
        'data' => $query->fetchAll(),
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => $total,
            'pages' => (int) ceil($total / $limit),
        ],
    ]);
} catch (Throwable $exception) {
    error_log('Laboratory list endpoint failed: ' . $exception->getMessage());
    respond(500, ['error' => 'Unable to retrieve laboratory records']);
}