<?php
declare(strict_types=1);

// GET /api/laboratory/get.php?patient_id=123&limit=50&offset=0
// Requires DB_DSN, DB_USER, and DB_PASSWORD environment variables.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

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

session_start();
$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
$role = $_SESSION['role'] ?? null;
if (!$userId || !in_array($role, ['patient', 'doctor', 'lab_technician', 'admin'], true)) {
	respond(401, ['error' => 'Authentication required']);
}

$patientId = filter_input(INPUT_GET, 'patient_id', FILTER_VALIDATE_INT);
if ($role === 'patient') {
	$patientId = $userId;
} elseif ($patientId === false || $patientId === null || $patientId < 1) {
	respond(400, ['error' => 'A valid patient_id is required']);
}

$limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT);
$offset = filter_input(INPUT_GET, 'offset', FILTER_VALIDATE_INT);
$limit = ($limit === false || $limit === null) ? 50 : max(1, min(100, $limit));
$offset = ($offset === false || $offset === null) ? 0 : max(0, $offset);

try {
	$pdo = new PDO(
		getenv('DB_DSN') ?: '',
		getenv('DB_USER') ?: '',
		getenv('DB_PASSWORD') ?: '',
		[PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
	);

	// Restrict access to a patient's own results unless the requester is staff.
	if ($role !== 'patient') {
		$check = $pdo->prepare('SELECT 1 FROM patients WHERE id = :patient_id');
		$check->execute(['patient_id' => $patientId]);
		if (!$check->fetchColumn()) {
			respond(404, ['error' => 'Patient not found']);
		}
	}

	$stmt = $pdo->prepare(
		'SELECT id, patient_id, test_name, result, units, reference_range, status, ordered_at, resulted_at
		 FROM laboratory_results
		 WHERE patient_id = :patient_id
		 ORDER BY ordered_at DESC, id DESC
		 LIMIT :limit OFFSET :offset'
	);
	$stmt->bindValue(':patient_id', $patientId, PDO::PARAM_INT);
	$stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
	$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
	$stmt->execute();

	respond(200, ['data' => $stmt->fetchAll(), 'pagination' => ['limit' => $limit, 'offset' => $offset]]);
} catch (Throwable $e) {
	error_log('Laboratory API error: ' . $e->getMessage());
	respond(500, ['error' => 'Internal server error']);
}
