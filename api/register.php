<?php
// api/register.php — регистрация нового пользователя
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$data    = json_decode(file_get_contents('php://input'), true);
$name    = trim($data['name']     ?? '');
$email   = trim($data['email']    ?? '');
$password = trim($data['password'] ?? '');

// Валидация
if (!$name || !$email || !$password) {
    echo json_encode(['error' => 'Заполните все поля']);
    exit;
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['error' => 'Неверный формат email']);
    exit;
}
if (strlen($password) < 6) {
    echo json_encode(['error' => 'Пароль должен быть не менее 6 символов']);
    exit;
}

// Проверить, не занят ли email
$stmt = $pdo->prepare("SELECT id FROM users WHERE email = :email");
$stmt->execute([':email' => $email]);
if ($stmt->fetch()) {
    echo json_encode(['error' => 'Этот email уже зарегистрирован']);
    exit;
}

// Хэшировать пароль и записать в БД
$hash = password_hash($password, PASSWORD_BCRYPT);
$stmt = $pdo->prepare(
    "INSERT INTO users (name, email, password_hash, role, status) VALUES (:name, :email, :hash, 'user', 'active')"
);
$stmt->execute([
    ':name'  => htmlspecialchars($name),
    ':email' => $email,
    ':hash'  => $hash,
]);

$userId = $pdo->lastInsertId();
echo json_encode([
    'success' => true,
    'user'    => [
        'id'    => (int)$userId,
        'name'  => htmlspecialchars($name),
        'email' => $email,
        'role'  => 'user',
    ]
]);
