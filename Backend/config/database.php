<?php
/* PDO connection to MySQL */
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function getDatabaseConnection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = trim((string) (getenv('DB_HOST') ?: '127.0.0.1')); 
    $port = (string) (getenv('DB_PORT') ?: '3306');
    $name = trim((string) (getenv('DB_NAME') ?: ''));
    $user = trim((string) (getenv('DB_USER') ?: ''));
    $password = getenv('DB_PASSWORD');

    if ($name === '' || $user === '' || $password === false) {
        throw new RuntimeException('Database configuration is incomplete.');
    }

    if (!preg_match('/^[a-zA-Z0-9_]+$/', $name)) {
        throw new RuntimeException('Invalid database name.');
    }

    if (!preg_match('/^[1-9][0-9]*$/', $port) || (int) $port > 65535) {
        throw new RuntimeException('Invalid database port.');
    }

    if ($host === '' || preg_match('/[;\\s]/', $host)) {
        throw new RuntimeException('Invalid database host.');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        $host,
        (int) $port,
        $name
    );

    $pdo = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
    ]);

    return $pdo;
}