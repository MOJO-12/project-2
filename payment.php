<?php


header('Content-Type: application/json');
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['status'=>'error','message'=>'You must be logged in to make a payment.']);
    exit;
}

$data   = json_decode(file_get_contents('php://input'), true);
$action = isset($data['action']) ? $data['action'] : '';
$userId = (int)$_SESSION['user_id'];


if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'pdf_receipt') {
    $action = 'pdf_receipt';
    $data   = $_GET;
}

try {
    $pdo = Database::getConnection();

    
    if ($action === 'initiate') {
        $slotId      = isset($data['slot_id'])      ? (int)$data['slot_id']                     : 0;
        $phone       = isset($data['phone'])        ? trim($data['phone'])                      : '';
        $numberPlate = isset($data['number_plate']) ? strtoupper(trim($data['number_plate']))   : '';
        $hours       = isset($data['duration_hours']) ? (int)$data['duration_hours']            : 1;

        if ($slotId <= 0 || empty($phone) || empty($numberPlate)) {
            http_response_code(400);
            echo json_encode(['status'=>'error','message'=>'Slot ID, phone number and number plate are required.']);
            exit;
        }
        if ($hours < 1 || $hours > 24) { $hours = 1; }

        if (!preg_match('/^(07|01|\+2547|\+2541|2547|2541)\d{8}$/', $phone)) {
            http_response_code(400);
            echo json_encode(['status'=>'error','message'=>'Please enter a valid Kenyan phone number (e.g. 0712345678).']);
            exit;
        }

        $slotStmt = $pdo->prepare('SELECT id, slot_number, zone, price, is_booked FROM parking_slots WHERE id=:id LIMIT 1');
        $slotStmt->execute([':id'=>$slotId]);
        $slot = $slotStmt->fetch();

        if (!$slot)          { http_response_code(404); echo json_encode(['status'=>'error','message'=>'Slot not found.']); exit; }
        if ($slot['is_booked']) { http_response_code(409); echo json_encode(['status'=>'error','message'=>'This slot was just booked by someone else. Please choose another.']); exit; }

        $pendingCheck = $pdo->prepare("SELECT id FROM payments WHERE user_id=:uid AND slot_id=:sid AND payment_status='pending' LIMIT 1");
        $pendingCheck->execute([':uid'=>$userId,':sid'=>$slotId]);
        if ($pendingCheck->fetch()) {
            http_response_code(409);
            echo json_encode(['status'=>'error','message'=>'You already have a pending payment for this slot.']);
            exit;
        }

        // Normalize phone
        $phone = preg_replace('/^\+/', '', $phone);
        if (substr($phone, 0, 1) === '0') $phone = '254' . substr($phone, 1);

        $totalAmount       = (float)$slot['price'] * $hours;
        $checkoutRequestId = 'SIM-' . strtoupper(substr(md5(uniqid()), 0, 10));

        $insertPayment = $pdo->prepare(
            "INSERT INTO payments (user_id, slot_id, phone_number, number_plate, amount, duration_hours, payment_status, checkout_request_id, created_at)
             VALUES (:uid, :sid, :phone, :plate, :amount, :dur, 'pending', :crid, NOW())"
        );
        $insertPayment->execute([
            ':uid'   => $userId, ':sid'  => $slotId,
            ':phone' => $phone,  ':plate'=> $numberPlate,
            ':amount'=> $totalAmount, ':dur' => $hours,
            ':crid'  => $checkoutRequestId,
        ]);

        echo json_encode([
            'status'              => 'success',
            'message'             => 'STK Push sent! Check your phone (' . $phone . ') and enter your M-Pesa PIN.',
            'payment_id'          => $pdo->lastInsertId(),
            'checkout_request_id' => $checkoutRequestId,
            'amount'              => $totalAmount,
            'duration_hours'      => $hours,
            'slot_number'         => $slot['slot_number'],
        ]);

    
    } elseif ($action === 'confirm') {
        $paymentId = isset($data['payment_id']) ? (int)$data['payment_id'] : 0;

        if ($paymentId <= 0) { http_response_code(400); echo json_encode(['status'=>'error','message'=>'Invalid payment ID.']); exit; }

        $payStmt = $pdo->prepare("SELECT * FROM payments WHERE id=:id AND user_id=:uid AND payment_status='pending' LIMIT 1");
        $payStmt->execute([':id'=>$paymentId,':uid'=>$userId]);
        $payment = $payStmt->fetch();

        if (!$payment) { http_response_code(404); echo json_encode(['status'=>'error','message'=>'Payment not found or already processed.']); exit; }

        $slotStmt = $pdo->prepare('SELECT is_booked FROM parking_slots WHERE id=:id LIMIT 1');
        $slotStmt->execute([':id'=>$payment['slot_id']]);
        $slot = $slotStmt->fetch();

        if ($slot['is_booked']) {
            $pdo->prepare("UPDATE payments SET payment_status='failed' WHERE id=:id")->execute([':id'=>$paymentId]);
            http_response_code(409);
            echo json_encode(['status'=>'error','message'=>'Slot was taken while you were paying. Please choose another slot.']);
            exit;
        }

        $mpesaRef  = 'MPE' . strtoupper(substr(md5(uniqid()), 0, 8));
        $hours     = (int)$payment['duration_hours'];
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . $hours . ' hours'));
        $qrToken   = bin2hex(random_bytes(16));

        $pdo->beginTransaction();

        $pdo->prepare(
            "UPDATE payments SET payment_status='completed', mpesa_receipt=:ref, paid_at=NOW() WHERE id=:id"
        )->execute([':ref'=>$mpesaRef,':id'=>$paymentId]);

        $pdo->prepare(
            "INSERT INTO reservations (user_id, slot_id, duration_hours, total_cost, expires_at, qr_token, status, booked_at)
             VALUES (:uid, :sid, :dur, :cost, :exp, :qr, 'active', NOW())"
        )->execute([':uid'=>$userId,':sid'=>$payment['slot_id'],':dur'=>$hours,':cost'=>$payment['amount'],':exp'=>$expiresAt,':qr'=>$qrToken]);

        $resId = $pdo->lastInsertId();
        $pdo->prepare("UPDATE payments SET reservation_id=:rid WHERE id=:id")->execute([':rid'=>$resId,':id'=>$paymentId]);
        $pdo->prepare('UPDATE parking_slots SET is_booked=1 WHERE id=:id')->execute([':id'=>$payment['slot_id']]);
        $pdo->commit();

        echo json_encode([
            'status'         => 'success',
            'message'        => 'Payment confirmed! Slot reserved. M-Pesa Ref: ' . $mpesaRef,
            'mpesa_receipt'  => $mpesaRef,
            'reservation_id' => $resId,
            'qr_token'       => $qrToken,
            'expires_at'     => $expiresAt,
            'duration_hours' => $hours,
            'amount'         => $payment['amount'],
        ]);

    
    } elseif ($action === 'cancel_payment') {
        $paymentId = isset($data['payment_id']) ? (int)$data['payment_id'] : 0;
        $pdo->prepare(
            "UPDATE payments SET payment_status='cancelled' WHERE id=:id AND user_id=:uid AND payment_status='pending'"
        )->execute([':id'=>$paymentId,':uid'=>$userId]);
        echo json_encode(['status'=>'success','message'=>'Payment cancelled.']);

    
    } elseif ($action === 'pdf_receipt') {
        $reservationId = isset($data['reservation_id']) ? (int)$data['reservation_id'] : 0;
        if ($reservationId <= 0) { http_response_code(400); echo json_encode(['status'=>'error','message'=>'Invalid reservation ID.']); exit; }

        $stmt = $pdo->prepare(
            "SELECT r.id, r.status, r.booked_at, r.expires_at, r.duration_hours, r.total_cost, r.qr_token,
                    u.name AS user_name, u.email AS user_email,
                    ps.slot_number, ps.zone, ps.price,
                    p.phone_number, p.number_plate, p.mpesa_receipt, p.amount, p.paid_at
             FROM reservations r
             JOIN users u          ON r.user_id = u.id
             JOIN parking_slots ps ON r.slot_id  = ps.id
             LEFT JOIN payments p  ON p.reservation_id = r.id
             WHERE r.id = :rid AND r.user_id = :uid
             LIMIT 1"
        );
        $stmt->execute([':rid'=>$reservationId,':uid'=>$userId]);
        $receipt = $stmt->fetch();

        if (!$receipt) { http_response_code(404); echo json_encode(['status'=>'error','message'=>'Receipt not found.']); exit; }

        echo json_encode(['status'=>'success','receipt'=>$receipt]);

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