<?php
declare(strict_types=1);

/**
 * OOP-MVC Medical Management System
 * Backend/api/pharmacy/dispense.php
 * Dispenses medication stock and records the transaction.
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    header('Allow: POST, OPTIONS');
    respond(204, []);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST, OPTIONS');
    respond(405, ['success' => false, 'message' => 'Method not allowed']);
}

$rawBody = file_get_contents('php://input');
$input = json_decode($rawBody ?: '', true);
if (!is_array($input)) {
    $input = $_POST;
}

$medicationId = $input['medication_id'] ?? $input['medicine_id'] ?? $input['item_id'] ?? null;
$quantity = $input['quantity'] ?? $input['qty'] ?? null;

if (!is_numeric($medicationId) || (int) $medicationId <= 0) {
    respond(422, ['success' => false, 'message' => 'A valid medication_id is required']);
}
if (!is_numeric($quantity) || (int) $quantity <= 0) {
    respond(422, ['success' => false, 'message' => 'Quantity must be a positive integer']);
}

$quantity = (int) $quantity;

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
    $pdo->beginTransaction();

    $stockTable = null;
    $stockColumn = null;
    $idColumn = null;

    foreach (['inventory', 'medications', 'medicines', 'pharmacy_stock'] as $table) {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.columns '
            . 'WHERE table_schema = DATABASE() AND table_name = :table'
        );
        $stmt->execute(['table' => $table]);
        if ((int) $stmt->fetchColumn() === 0) {
            continue;
        }

        $columns = $pdo->prepare(
            'SELECT column_name FROM information_schema.columns '
            . 'WHERE table_schema = DATABASE() AND table_name = :table'
        );
        $columns->execute(['table' => $table]);
        $available = array_map('strtolower', $columns->fetchAll(PDO::FETCH_COLUMN));

        $idCandidate = in_array('medication_id', $available, true)
            ? 'medication_id'
            : (in_array('medicine_id', $available, true) ? 'medicine_id' : 'id');
        $stockCandidate = null;
        foreach (['quantity', 'stock_quantity', 'quantity_in_stock', 'stock'] as $candidate) {
            if (in_array($candidate, $available, true)) {
                $stockCandidate = $candidate;
                break;
            }
        }

        if ($stockCandidate !== null && in_array($idCandidate, $available, true)) {
            $stockTable = $table;
            $stockColumn = $stockCandidate;
            $idColumn = $idCandidate;
            break;
        }
    }

    if ($stockTable === null) {
        $pdo->rollBack();
        respond(500, ['success' => false, 'message' => 'Compatible medication stock table was not found']);
    }

    $select = $pdo->prepare(
        'SELECT ' . $stockColumn . ' FROM ' . $stockTable
        . ' WHERE ' . $idColumn . ' = :id FOR UPDATE'
    );
    $select->execute(['id' => (int) $medicationId]);
    $row = $select->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        $pdo->rollBack();
        respond(404, ['success' => false, 'message' => 'Medication not found']);
    }

    $stock = (int) $row[$stockColumn];
    if ($stock < $quantity) {
        $pdo->rollBack();
        respond(409, [
            'success' => false,
            'message' => 'Insufficient stock',
            'available' => $stock,
        ]);
    }

    $update = $pdo->prepare(
        'UPDATE ' . $stockTable . ' SET ' . $stockColumn . ' = ' . $stockColumn
        . ' - :quantity WHERE ' . $idColumn . ' = :id'
    );
    $update->execute(['quantity' => $quantity, 'id' => (int) $medicationId]);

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

    $dispenseId = null;
    if ($logTable !== null) {
        $columns = $pdo->prepare(
            'SELECT column_name FROM information_schema.columns '
            . 'WHERE table_schema = DATABASE() AND table_name = :table'
        );
        $columns->execute(['table' => $logTable]);
        $available = array_map('strtolower', $columns->fetchAll(PDO::FETCH_COLUMN));

        $values = [];
        $medicationColumn = in_array('medication_id', $available, true)
            ? 'medication_id'
            : (in_array('medicine_id', $available, true) ? 'medicine_id' : null);
        $quantityColumn = in_array('quantity', $available, true)
            ? 'quantity'
            : (in_array('qty', $available, true) ? 'qty' : null);

        if ($medicationColumn !== null && $quantityColumn !== null) {
            $values[$medicationColumn] = (int) $medicationId;
            $values[$quantityColumn] = $quantity;

            foreach ([
                'prescription_id' => $input['prescription_id'] ?? null,
                'patient_id' => $input['patient_id'] ?? null,
                'dispensed_by' => $input['dispensed_by'] ?? null,
            ] as $column => $value) {
                if ($value !== null && in_array($column, $available, true)) {
                    $values[$column] = $value;
                }
            }

            $names = array_keys($values);
            $placeholders = array_map(static fn(string $name): string => ':' . $name, $names);
            $insert = $pdo->prepare(
                'INSERT INTO ' . $logTable . ' (' . implode(', ', $names)
                . ') VALUES (' . implode(', ', $placeholders) . ')'
            );
            $insert->execute($values);
            $dispenseId = $pdo->lastInsertId();
        }
    }

    $pdo->commit();

    respond(200, [
        'success' => true,
        'message' => 'Medication dispensed successfully',
        'data' => [
            'dispense_id' => $dispenseId,
            'medication_id' => (int) $medicationId,
            'quantity_dispensed' => $quantity,
            'remaining_stock' => $stock - $quantity,
        ],
    ]);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }

    respond(500, ['success' => false, 'message' => 'Unable to dispense medication']);
}










