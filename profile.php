<?php


header('Content-Type: application/json');
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['status'=>'error','message'=>'Not logged in.']);
    exit;
}

$userId = (int)$_SESSION['user_id'];
$data   = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $_GET['action'] ?? ($data['action'] ?? '');

try {
    $pdo = Database::getConnection();

    
    if ($action === 'get' || $_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->prepare('SELECT id, name, email, role, phone FROM users WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$userId]);
        $user = $stmt->fetch();
        echo json_encode(['status'=>'success','user'=>$user]);

    
    } elseif ($action === 'update') {
        $name  = isset($data['name'])  ? trim($data['name'])  : '';
        $phone = isset($data['phone']) ? trim($data['phone']) : '';

        if (empty($name)) { http_response_code(400); echo json_encode(['status'=>'error','message'=>'Name is required.']); exit; }

        $pdo->prepare('UPDATE users SET name=:name, phone=:phone, updated_at=NOW() WHERE id=:id')
            ->execute([':name'=>$name,':phone'=>$phone,':id'=>$userId]);

        $_SESSION['user_name'] = $name;
        echo json_encode(['status'=>'success','message'=>'Profile updated successfully.','name'=>$name]);

    
    } elseif ($action === 'change_password') {
        $currentPw = $data['current_password'] ?? '';
        $newPw     = $data['new_password']     ?? '';

        if (empty($currentPw) || empty($newPw)) {
            http_response_code(400);
            echo json_encode(['status'=>'error','message'=>'Current and new passwords are required.']);
            exit;
        }
        if (strlen($newPw) < 6) {
            http_response_code(400);
            echo json_encode(['status'=>'error','message'=>'New password must be at least 6 characters.']);
            exit;
        }

        $stmt = $pdo->prepare('SELECT password FROM users WHERE id=:id LIMIT 1');
        $stmt->execute([':id'=>$userId]);
        $row = $stmt->fetch();

        if (!$row || !password_verify($currentPw, $row['password'])) {
            http_response_code(401);
            echo json_encode(['status'=>'error','message'=>'Current password is incorrect.']);
            exit;
        }

        $hash = password_hash($newPw, PASSWORD_BCRYPT);
        $pdo->prepare('UPDATE users SET password=:pw, updated_at=NOW() WHERE id=:id')
            ->execute([':pw'=>$hash,':id'=>$userId]);

        echo json_encode(['status'=>'success','message'=>'Password changed successfully.']);

    } else {
        http_response_code(400);
        echo json_encode(['status'=>'error','message'=>'Unknown action.']);
    }

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['status'=>'error','message'=>'A database error occurred.']);
}
?>