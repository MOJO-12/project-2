<?php

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, DELETE');

if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['status'=>'error','message'=>'Access denied. Admins only.']);
    exit;
}

$action = isset($_GET['action']) ? $_GET['action'] : '';


if ($action === 'export_csv') {
    try {
        $pdo = Database::getConnection();
        $transactions = $pdo->query(
            "SELECT p.id, u.name AS user_name, u.email, p.phone_number, p.number_plate,
                    ps.slot_number, ps.zone, p.amount, p.duration_hours, p.payment_status,
                    p.mpesa_receipt, p.created_at, p.paid_at
             FROM payments p
             JOIN users u         ON p.user_id = u.id
             JOIN parking_slots ps ON p.slot_id = ps.id
             ORDER BY p.created_at DESC"
        )->fetchAll();

        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="parkgo_revenue_' . date('Ymd_His') . '.csv"');

        $out = fopen('php://output', 'w');
        fputcsv($out, ['ID','User','Email','Phone','Plate','Slot','Zone','Amount (KES)','Hours','Status','M-Pesa Ref','Initiated','Paid At']);
        foreach ($transactions as $t) {
            fputcsv($out, [
                $t['id'], $t['user_name'], $t['email'], $t['phone_number'], $t['number_plate'],
                $t['slot_number'], $t['zone'], $t['amount'], $t['duration_hours'],
                $t['payment_status'], $t['mpesa_receipt'] ?? '', $t['created_at'], $t['paid_at'] ?? ''
            ]);
        }
        fclose($out);
        exit;
    } catch (PDOException $e) {
        http_response_code(500);
        header('Content-Type: application/json');
        echo json_encode(['status'=>'error','message'=>'Export failed.']);
        exit;
    }
}

try {
    $pdo = Database::getConnection();

   
    if ($action === 'stats') {
        $stmt  = $pdo->query('SELECT * FROM admin_stats_view LIMIT 1');
        $stats = $stmt->fetch();
        if (!$stats) {
            $stats = [
                'total_users'        => $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
                'available_slots'    => $pdo->query('SELECT COUNT(*) FROM parking_slots WHERE is_booked=0')->fetchColumn(),
                'total_reservations' => $pdo->query("SELECT COUNT(*) FROM reservations WHERE status='active'")->fetchColumn(),
                'total_bookings'     => $pdo->query('SELECT COUNT(*) FROM reservations')->fetchColumn(),
                'total_revenue'      => $pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE payment_status='completed'")->fetchColumn(),
            ];
        }
        echo json_encode(['status'=>'success','data'=>$stats]);

    
    } elseif ($action === 'users') {
        $search = isset($_GET['search']) ? '%' . trim($_GET['search']) . '%' : '%';
        $stmt   = $pdo->prepare('SELECT id, name, email, role FROM users WHERE name LIKE :s OR email LIKE :s ORDER BY id DESC');
        $stmt->execute([':s' => $search]);
        echo json_encode(['status'=>'success','users'=>$stmt->fetchAll()]);

    
    } elseif ($action === 'reservations') {
        $search = isset($_GET['search']) ? '%' . trim($_GET['search']) . '%' : '%';
        $stmt   = $pdo->prepare(
            "SELECT r.id, r.status, r.booked_at, r.expires_at, r.duration_hours, r.total_cost,
                    u.name AS user_name, u.email AS user_email,
                    ps.slot_number, ps.zone, ps.price,
                    p.phone_number, p.number_plate, p.mpesa_receipt, p.payment_status
             FROM reservations r
             JOIN users u          ON r.user_id = u.id
             JOIN parking_slots ps ON r.slot_id  = ps.id
             LEFT JOIN payments p  ON p.reservation_id = r.id
             WHERE u.name LIKE :s OR u.email LIKE :s OR ps.slot_number LIKE :s OR p.number_plate LIKE :s
             ORDER BY r.booked_at DESC"
        );
        $stmt->execute([':s' => $search]);
        echo json_encode(['status'=>'success','reservations'=>$stmt->fetchAll()]);

    
    } elseif ($action === 'slots') {
        $search = isset($_GET['search']) ? '%' . trim($_GET['search']) . '%' : '%';
        $stmt   = $pdo->prepare('SELECT * FROM parking_slots WHERE slot_number LIKE :s OR zone LIKE :s ORDER BY slot_number ASC');
        $stmt->execute([':s' => $search]);
        echo json_encode(['status'=>'success','slots'=>$stmt->fetchAll()]);

    
    } elseif ($action === 'revenue') {
        $summary = $pdo->query(
            "SELECT
                COUNT(*)                                                          AS total_transactions,
                COALESCE(SUM(CASE WHEN payment_status='completed' THEN amount ELSE 0 END),0) AS total_collected,
                COUNT(CASE WHEN payment_status='completed' THEN 1 END)            AS completed_count,
                COUNT(CASE WHEN payment_status='pending'   THEN 1 END)            AS pending_count,
                COUNT(CASE WHEN payment_status='cancelled' THEN 1 END)            AS cancelled_count,
                COUNT(CASE WHEN payment_status='failed'    THEN 1 END)            AS failed_count
             FROM payments"
        )->fetch();

       
        $chartData = $pdo->query(
            "SELECT DATE_FORMAT(paid_at,'%Y-%m') AS month,
                    COALESCE(SUM(amount),0)       AS revenue,
                    COUNT(*)                      AS bookings
             FROM payments
             WHERE payment_status='completed' AND paid_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
             GROUP BY month ORDER BY month ASC"
        )->fetchAll();

        $transactions = $pdo->query(
            "SELECT p.id, p.phone_number, p.number_plate, p.amount, p.duration_hours,
                    p.payment_status, p.mpesa_receipt, p.created_at, p.paid_at,
                    u.name AS user_name, u.email AS user_email,
                    ps.slot_number, ps.zone
             FROM payments p
             JOIN users u          ON p.user_id = u.id
             JOIN parking_slots ps ON p.slot_id  = ps.id
             ORDER BY p.created_at DESC LIMIT 200"
        )->fetchAll();

        echo json_encode(['status'=>'success','summary'=>$summary,'chart_data'=>$chartData,'transactions'=>$transactions]);

    
    } elseif ($action === 'add_slot' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data       = json_decode(file_get_contents('php://input'), true);
        $slotNumber = isset($data['slot_number']) ? trim($data['slot_number']) : '';
        $zone       = isset($data['zone'])        ? trim($data['zone'])        : '';
        $price      = isset($data['price'])       ? (float)$data['price']      : 0;

        if (empty($slotNumber) || empty($zone) || $price <= 0) {
            http_response_code(400);
            echo json_encode(['status'=>'error','message'=>'slot_number, zone and price are required.']);
            exit;
        }
        $pdo->prepare('INSERT INTO parking_slots (slot_number, zone, price, is_booked) VALUES (:sn, :zone, :price, 0)')
            ->execute([':sn'=>$slotNumber,':zone'=>$zone,':price'=>$price]);
        echo json_encode(['status'=>'success','message'=>'Parking slot added successfully.']);

    
    } elseif ($action === 'delete_slot' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data   = json_decode(file_get_contents('php://input'), true);
        $slotId = isset($data['slot_id']) ? (int)$data['slot_id'] : 0;

        if ($slotId <= 0) { http_response_code(400); echo json_encode(['status'=>'error','message'=>'Invalid slot ID.']); exit; }

        $check = $pdo->prepare('SELECT is_booked FROM parking_slots WHERE id=:id LIMIT 1');
        $check->execute([':id'=>$slotId]);
        $slot = $check->fetch();

        if (!$slot)          { http_response_code(404); echo json_encode(['status'=>'error','message'=>'Slot not found.']); exit; }
        if ($slot['is_booked']) { http_response_code(409); echo json_encode(['status'=>'error','message'=>'Cannot delete a booked slot.']); exit; }

        $pdo->prepare('DELETE FROM parking_slots WHERE id=:id')->execute([':id'=>$slotId]);
        echo json_encode(['status'=>'success','message'=>'Slot deleted successfully.']);

    
    } elseif ($action === 'release_slot' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data   = json_decode(file_get_contents('php://input'), true);
        $slotId = isset($data['slot_id']) ? (int)$data['slot_id'] : 0;

        if ($slotId <= 0) { http_response_code(400); echo json_encode(['status'=>'error','message'=>'Invalid slot ID.']); exit; }

        $pdo->beginTransaction();
        // Cancel any active reservation for this slot
        $pdo->prepare("UPDATE reservations SET status='cancelled' WHERE slot_id=:sid AND status='active'")
            ->execute([':sid'=>$slotId]);
        // Free the slot
        $pdo->prepare('UPDATE parking_slots SET is_booked=0 WHERE id=:id')
            ->execute([':id'=>$slotId]);
        $pdo->commit();

        echo json_encode(['status'=>'success','message'=>'Slot released successfully.']);

    
    } elseif ($action === 'delete_user' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data   = json_decode(file_get_contents('php://input'), true);
        $userId = isset($data['user_id']) ? (int)$data['user_id'] : 0;

        if ($userId <= 0) { http_response_code(400); echo json_encode(['status'=>'error','message'=>'Invalid user ID.']); exit; }
        if ($userId === (int)$_SESSION['user_id']) { http_response_code(403); echo json_encode(['status'=>'error','message'=>'You cannot delete your own account.']); exit; }

        $pdo->prepare('DELETE FROM users WHERE id=:id')->execute([':id'=>$userId]);
        echo json_encode(['status'=>'success','message'=>'User deleted successfully.']);

    
    } elseif ($action === 'update_profile' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $data  = json_decode(file_get_contents('php://input'), true);
        $uid   = isset($data['user_id'])  ? (int)$data['user_id'] : (int)$_SESSION['user_id'];
        $name  = isset($data['name'])     ? trim($data['name'])   : '';
        $phone = isset($data['phone'])    ? trim($data['phone'])  : '';

        if (empty($name)) { http_response_code(400); echo json_encode(['status'=>'error','message'=>'Name is required.']); exit; }

        $params = [':name'=>$name,':phone'=>$phone,':id'=>$uid,':updated'=>date('Y-m-d H:i:s')];
        $pdo->prepare('UPDATE users SET name=:name, phone=:phone, updated_at=:updated WHERE id=:id')
            ->execute($params);
        echo json_encode(['status'=>'success','message'=>'Profile updated.']);

    } else {
        http_response_code(400);
        echo json_encode(['status'=>'error','message'=>'Unknown or missing action.']);
    }

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['status'=>'error','message'=>'A database error occurred.']);
}
?>