<?php
// api/login.php — авторизация с защитой от перебора + bcrypt
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$data     = json_decode(file_get_contents('php://input'), true);
$login    = trim($data['login']    ?? '');
$password = trim($data['password'] ?? '');

if (!$login || !$password) {
    echo json_encode(['error' => 'Введите логин и пароль']);
    exit;
}

// Найти пользователя по email ИЛИ имени
$stmt = $pdo->prepare(
    "SELECT * FROM users WHERE email = :login OR name = :login2 LIMIT 1"
);
$stmt->execute([':login' => $login, ':login2' => $login]);
$user = $stmt->fetch();

if (!$user) {
    echo json_encode(['error' => 'Неверный логин или пароль']);
    exit;
}

// Проверить блокировку
if (!empty($user['locked_until']) && strtotime($user['locked_until']) > time()) {
    $secs = strtotime($user['locked_until']) - time();
    echo json_encode(['error' => "Аккаунт заблокирован. Повторите через {$secs} сек."]);
    exit;
}

// Проверить пароль через bcrypt
$ok = password_verify($password, $user['password_hash']);

if (!$ok) {
    $attempts = (int)$user['login_attempts'] + 1;
    if ($attempts >= 5) {
        $lockedUntil = date('Y-m-d H:i:s', time() + 30);
        $pdo->prepare(
            "UPDATE users SET login_attempts = 0, locked_until = :lu WHERE id = :id"
        )->execute([':lu' => $lockedUntil, ':id' => $user['id']]);
        echo json_encode(['error' => 'Заблокировано на 30 секунд (5 неудачных попыток)']);
    } else {
        $pdo->prepare(
            "UPDATE users SET login_attempts = :a WHERE id = :id"
        )->execute([':a' => $attempts, ':id' => $user['id']]);
        echo json_encode(['error' => "Неверный логин или пароль. Попытка {$attempts}/5"]);
    }
    exit;
}

// Успех — сбросить счётчик попыток
$pdo->prepare(
    "UPDATE users SET login_attempts = 0, locked_until = NULL WHERE id = :id"
)->execute([':id' => $user['id']]);

echo json_encode([
    'success' => true,
    'user'    => [
        'id'    => (int)$user['id'],
        'name'  => $user['name'],
        'email' => $user['email'],
        'role'  => $user['role'],
    ]
]);