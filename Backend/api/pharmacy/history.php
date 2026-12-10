<!-- 
  OOP-MVC Medical Management System
  Backend/api/pharmacy/history.php
  Retrieves the history of dispensed medications.
 -->
<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    header('Allow: GET, OPTIONS');
    respond(204, []);
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');
    respond(405, ['success' => false, 'message' => 'Method not allowed']);
}

try {
    $pdo = $GLOBALS['pdo'] ?? $GLOBALS['db'] ?? null;

    if (!$pdo instanceof PDO) {
        $databaseFiles = [
            __DIR__ . '/../../config/database.php',
            __DIR__ . '/../../config/Database.php',
        ];

        foreach ($databaseFiles as $databaseFile) {
            if (is_file($databaseFile)) {
                $loaded = require $databaseFile;
                $pdo = $loaded instanceof PDO ? $loaded : ($GLOBALS['pdo'] ?? $GLOBALS['db'] ?? $pdo);
                break;
            }
        }
    }

    if (!$pdo instanceof PDO) {
        respond(500, ['success' => false, 'message' => 'Database connection is unavailable']);
    }

    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $logTable = null;
    foreach (['dispenses', 'dispensations', 'medication_dispenses', 'pharmacy_dispenses'] as $table) {
        $check = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.tables '
            . 'WHERE table_schema = DATABASE() AND table_name = :table'
        );
        $check->execute(['table' => $table]);
        if ((int) $check->fetchColumn() > 0) {
            $logTable = $table;
            break;
        }
    }

    if ($logTable === null) {
        respond(500, ['success' => false, 'message' => 'No dispense history table found']);
    }

    $query = $pdo->prepare('SELECT * FROM ' . $logTable . ' ORDER BY id DESC');
    $query->execute();
    $history = $query->fetchAll(PDO::FETCH_ASSOC);

    respond(200, ['success' => true, 'data' => $history]);
} catch (Throwable $exception) {
    respond(500, ['success' => false, 'message' => 'Unable to retrieve dispense history']);
}
