
<?php


header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');

require_once 'db.php';

try {
    $pdo  = Database::getConnection();
    $stmt = $pdo->query('SELECT * FROM parking_slots ORDER BY slot_number ASC');
    $slots = $stmt->fetchAll();

    echo json_encode(['status' => 'success', 'slots' => $slots]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Failed to fetch slots.']);
}
?>