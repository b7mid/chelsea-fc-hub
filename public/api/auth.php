<?php
declare(strict_types=1);
require_once __DIR__ . '/../security.php';
initSecureSession();
sendSecurityHeaders('application/json; charset=utf-8');

require_once __DIR__ . '/../db.php';

try {
    $pdo = getDbConnection();
    $action = $_GET['action'] ?? 'status';

    if ($action === 'status') {
        echo json_encode([
            'authenticated' => isset($_SESSION['user']),
            'user' => $_SESSION['user'] ?? null,
            'csrf_token' => getCsrfToken(),
            'db' => 'connected'
        ]);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        exit;
    }

    $rawBody = (string)file_get_contents('php://input');
    $input = json_decode($rawBody, true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    $bodyToken = is_string($input['csrf_token'] ?? null) ? $input['csrf_token'] : null;
    $suppliedToken = is_string($headerToken) && $headerToken !== '' ? $headerToken : $bodyToken;

    if (!verifyCsrfToken($suppliedToken)) {
        http_response_code(403);
        echo json_encode(['error' => 'Invalid or missing CSRF token']);
        exit;
    }

    if ($action === 'register') {
        $username = trim((string)($input['username'] ?? ''));
        $email    = strtolower(trim((string)($input['email'] ?? '')));
        $password = (string)($input['password'] ?? '');
        $era      = trim((string)($input['favorite_era'] ?? '2004-2021 Golden Era'));

        if (!preg_match('/^[A-Za-z0-9_.-]{3,30}$/', $username)) {
            http_response_code(400);
            echo json_encode(['error' => 'Username must be 3-30 alphanumeric/._- characters']);
            exit;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid email address']);
            exit;
        }
        if (strlen($password) < 8) {
            http_response_code(400);
            echo json_encode(['error' => 'Password must be at least 8 characters']);
            exit;
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('INSERT INTO users (username, email, password_hash, favorite_era) VALUES (?, ?, ?, ?)');
        $stmt->execute([$username, $email, $hash, $era !== '' ? $era : '2004-2021 Golden Era']);

        $user = ['id' => (int)$pdo->lastInsertId(), 'username' => $username, 'email' => $email, 'favorite_era' => $era];
        session_regenerate_id(true);
        $_SESSION['user'] = $user;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        http_response_code(201);
        echo json_encode(['authenticated' => true, 'user' => $user, 'csrf_token' => $_SESSION['csrf_token']]);
        exit;
    }

    if ($action === 'login') {
        $identity = trim((string)($input['identity'] ?? ''));
        $password = (string)($input['password'] ?? '');
        if ($identity === '' || $password === '') {
            http_response_code(400);
            echo json_encode(['error' => 'Username/email and password are required']);
            exit;
        }

        $stmt = $pdo->prepare('SELECT id, username, email, password_hash, favorite_era FROM users WHERE username = ? OR email = ? LIMIT 1');
        $stmt->execute([$identity, strtolower($identity)]);
        $row = $stmt->fetch();

        if (!$row || !password_verify($password, (string)$row['password_hash'])) {
            http_response_code(401);
            echo json_encode(['error' => 'Invalid credentials']);
            exit;
        }

        $user = [
            'id' => (int)$row['id'],
            'username' => (string)$row['username'],
            'email' => (string)$row['email'],
            'favorite_era' => (string)$row['favorite_era']
        ];
        session_regenerate_id(true);
        $_SESSION['user'] = $user;
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        echo json_encode(['authenticated' => true, 'user' => $user, 'csrf_token' => $_SESSION['csrf_token']]);
        exit;
    }

    if ($action === 'logout') {
        $_SESSION = [];
        session_destroy();
        initSecureSession();
        echo json_encode(['authenticated' => false, 'csrf_token' => getCsrfToken()]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['error' => 'Unknown auth action']);
} catch (PDOException $e) {
    if ((int)$e->getCode() === 23000) {
        http_response_code(409);
        echo json_encode(['error' => 'Username or email already registered']);
    } else {
        http_response_code(500);
        echo json_encode(['error' => 'Database error']);
    }
}
