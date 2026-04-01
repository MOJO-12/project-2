<?php


header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');

if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'You must be logged in to book a slot.']);
    exit;
}

$data   = json_decode(file_get_contents('php://input'), true);
$action = isset($data['action']) ? $data['action'] : '';

try {
    $pdo = Database::getConnection();

    
    if ($action === 'book') {
        $slotId  = isset($data['slot_id'])       ? (int)$data['slot_id']  : 0;
        $hours   = isset($data['duration_hours']) ? (int)$data['duration_hours'] : 1;
        $userId  = (int)$_SESSION['user_id'];

        if ($slotId <= 0) { http_response_code(400); echo json_encode(['status'=>'error','message'=>'Invalid slot ID.']); exit; }
        if ($hours < 1 || $hours > 24) { http_response_code(400); echo json_encode(['status'=>'error','message'=>'Duration must be 1–24 hours.']); exit; }

        $slotStmt = $pdo->prepare('SELECT id, is_booked, price FROM parking_slots WHERE id = :id LIMIT 1');
        $slotStmt->execute([':id' => $slotId]);
        $slot = $slotStmt->fetch();

        if (!$slot)          { http_response_code(404); echo json_encode(['status'=>'error','message'=>'Parking slot not found.']); exit; }
        if ($slot['is_booked']) { http_response_code(409); echo json_encode(['status'=>'error','message'=>'This slot is already booked.']); exit; }

        $dupCheck = $pdo->prepare("SELECT id FROM reservations WHERE user_id=:uid AND slot_id=:sid AND status='active' LIMIT 1");
        $dupCheck->execute([':uid' => $userId, ':sid' => $slotId]);
        if ($dupCheck->fetch()) { http_response_code(409); echo json_encode(['status'=>'error','message'=>'You already have an active reservation for this slot.']); exit; }

        $totalCost = (float)$slot['price'] * $hours;
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . $hours . ' hours'));
        $qrToken   = bin2hex(random_bytes(16));

        $pdo->beginTransaction();

        $resStmt = $pdo->prepare(
            "INSERT INTO reservations (user_id, slot_id, duration_hours, total_cost, expires_at, qr_token, status, booked_at)
             VALUES (:uid, :sid, :dur, :cost, :exp, :qr, 'active', NOW())"
        );
        $resStmt->execute([':uid'=>$userId,':sid'=>$slotId,':dur'=>$hours,':cost'=>$totalCost,':exp'=>$expiresAt,':qr'=>$qrToken]);

        $pdo->prepare('UPDATE parking_slots SET is_booked = 1 WHERE id = :id')->execute([':id' => $slotId]);
        $pdo->commit();

        echo json_encode(['status'=>'success','message'=>'Slot booked successfully!','qr_token'=>$qrToken,'expires_at'=>$expiresAt,'total_cost'=>$totalCost]);

    
    } elseif ($action === 'cancel') {
        $reservationId = isset($data['reservation_id']) ? (int)$data['reservation_id'] : 0;
        $userId        = (int)$_SESSION['user_id'];

        if ($reservationId <= 0) { http_response_code(400); echo json_encode(['status'=>'error','message'=>'Invalid reservation ID.']); exit; }

        $resStmt = $pdo->prepare("SELECT id, slot_id FROM reservations WHERE id=:id AND user_id=:uid AND status='active' LIMIT 1");
        $resStmt->execute([':id'=>$reservationId,':uid'=>$userId]);
        $reservation = $resStmt->fetch();

        if (!$reservation) { http_response_code(404); echo json_encode(['status'=>'error','message'=>'Reservation not found or already cancelled.']); exit; }

        $pdo->beginTransaction();
        $pdo->prepare("UPDATE reservations SET status='cancelled' WHERE id=:id")->execute([':id'=>$reservationId]);
        $pdo->prepare('UPDATE parking_slots SET is_booked=0 WHERE id=:id')->execute([':id'=>$reservation['slot_id']]);
        $pdo->commit();

        echo json_encode(['status'=>'success','message'=>'Reservation cancelled successfully.']);

    
    } elseif ($action === 'my_reservations') {
        $userId = (int)$_SESSION['user_id'];

        $stmt = $pdo->prepare(
            "SELECT r.id, r.status, r.booked_at, r.expires_at, r.duration_hours, r.total_cost, r.qr_token,
                    ps.slot_number, ps.zone, ps.price,
                    p.number_plate, p.mpesa_receipt
             FROM reservations r
             JOIN parking_slots ps ON r.slot_id = ps.id
             LEFT JOIN payments  p  ON p.reservation_id = r.id
             WHERE r.user_id = :uid AND r.status = 'active'
             ORDER BY r.booked_at DESC"
        );
        $stmt->execute([':uid' => $userId]);
        echo json_encode(['status'=>'success','reservations'=>$stmt->fetchAll()]);

    
    } elseif ($action === 'history') {
        $userId = (int)$_SESSION['user_id'];

        $stmt = $pdo->prepare(
            "SELECT r.id, r.status, r.booked_at, r.expires_at, r.duration_hours, r.total_cost, r.qr_token,
                    ps.slot_number, ps.zone, ps.price,
                    p.number_plate, p.mpesa_receipt, p.payment_status
             FROM reservations r
             JOIN parking_slots ps ON r.slot_id = ps.id
             LEFT JOIN payments  p  ON p.reservation_id = r.id
             WHERE r.user_id = :uid
             ORDER BY r.booked_at DESC
             LIMIT 100"
        );
        $stmt->execute([':uid' => $userId]);
        echo json_encode(['status'=>'success','reservations'=>$stmt->fetchAll()]);

    } else {
        http_response_code(400);
        echo json_encode(['status'=>'error','message'=>'Unknown action.']);
    }

} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['status'=>'error','message'=>'A database error occurred. Please try again.']);
}
?>