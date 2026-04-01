
<?php


header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/db.php';

define('MAX_LOGIN_ATTEMPTS', 5);
define('LOCKOUT_MINUTES',    15);
define('SESSION_TIMEOUT',    1800); 
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
    exit;
}

$data     = json_decode(file_get_contents('php://input'), true);
$email    = isset($data['email'])    ? trim($data['email'])    : '';
$password = isset($data['password']) ? trim($data['password']) : '';

if (empty($email) || empty($password)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Email and password are required.']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid email address.']);
    exit;
}

try {
    $pdo = Database::getConnection();

    $stmt = $pdo->prepare(
        'SELECT id, name, email, password, role, login_attempts, lockout_until
         FROM users WHERE email = :email LIMIT 1'
    );
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();

    if (!$user) {
        http_response_code(401);
        echo json_encode(['status' => 'error', 'message' => 'Invalid email or password.']);
        exit;
    }

    
    if ($user['lockout_until'] && new DateTime() < new DateTime($user['lockout_until'])) {
        $remaining = (int) ceil((strtotime($user['lockout_until']) - time()) / 60);
        http_response_code(429);
        echo json_encode([
            'status'  => 'error',
            'message' => 'Account locked due to too many failed attempts. Try again in ' . $remaining . ' minute(s).',
        ]);
        exit;
    }

    if (!password_verify($password, $user['password'])) {
        $attempts = (int)$user['login_attempts'] + 1;
        $lockout  = null;
        if ($attempts >= MAX_LOGIN_ATTEMPTS) {
            $lockout  = date('Y-m-d H:i:s', strtotime('+' . LOCKOUT_MINUTES . ' minutes'));
            $attempts = 0;
        }
        $pdo->prepare(
            'UPDATE users SET login_attempts = :a, lockout_until = :l WHERE id = :id'
        )->execute([':a' => $attempts, ':l' => $lockout, ':id' => $user['id']]);

        $left = MAX_LOGIN_ATTEMPTS - $attempts;
        $msg  = 'Invalid email or password.';
        if ($attempts > 0 && $left > 0) {
            $msg .= ' ' . $left . ' attempt(s) remaining before lockout.';
        } elseif ($lockout) {
            $msg = 'Too many failed attempts. Account locked for ' . LOCKOUT_MINUTES . ' minutes.';
        }
        http_response_code(401);
        echo json_encode(['status' => 'error', 'message' => $msg]);
        exit;
    }

    
    $pdo->prepare(
        'UPDATE users SET login_attempts = 0, lockout_until = NULL WHERE id = :id'
    )->execute([':id' => $user['id']]);

    session_regenerate_id(true);
    $_SESSION['user_id']       = $user['id'];
    $_SESSION['user_name']     = $user['name'];
    $_SESSION['user_role']     = $user['role'];
    $_SESSION['last_activity'] = time();

    echo json_encode([
        'status'          => 'success',
        'role'            => $user['role'],
        'message'         => 'Login successful.',
        'session_timeout' => SESSION_TIMEOUT,
        'user'            => [
            'id'    => $user['id'],
            'name'  => $user['name'],
            'email' => $user['email'],
            'role'  => $user['role'],
        ],
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Login failed. Please try again.']);
}
?>