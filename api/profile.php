<?php
// api/profile.php — обновление профиля: имя, email, пароль
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }
require_once __DIR__ . '/db.php';

$data   = json_decode(file_get_contents('php://input'), true);
$action = $data['action'] ?? '';
$userId = (int)($data['user_id'] ?? 0);

// forgot_password и reset_password не требуют user_id
$noAuthActions = ['forgot_password', 'reset_password'];
if (!$userId && !in_array($action, $noAuthActions)) {
    echo json_encode(['error' => 'Нет user_id']); exit;
}

// ── Обновить имя и email ──────────────────────────────────
if ($action === 'update_profile') {
    $name  = trim($data['name']  ?? '');
    $email = trim($data['email'] ?? '');

    if (!$name) { echo json_encode(['error' => 'Имя не может быть пустым']); exit; }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { echo json_encode(['error' => 'Неверный формат email']); exit; }

    // Проверить что email не занят другим пользователем
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = :email AND id != :id");
    $stmt->execute([':email' => $email, ':id' => $userId]);
    if ($stmt->fetch()) { echo json_encode(['error' => 'Этот email уже занят']); exit; }

    $pdo->prepare("UPDATE users SET name = :name, email = :email WHERE id = :id")
        ->execute([':name' => htmlspecialchars($name), ':email' => $email, ':id' => $userId]);

    echo json_encode(['success' => true, 'name' => htmlspecialchars($name), 'email' => $email]);
    exit;
}

// ── Изменить пароль ───────────────────────────────────────
if ($action === 'change_password') {
    $currentPwd = $data['current_password'] ?? '';
    $newPwd     = $data['new_password']     ?? '';
    $confirmPwd = $data['confirm_password'] ?? '';

    if (!$currentPwd || !$newPwd || !$confirmPwd) {
        echo json_encode(['error' => 'Заполните все поля']); exit;
    }
    if ($newPwd !== $confirmPwd) {
        echo json_encode(['error' => 'Новые пароли не совпадают']); exit;
    }
    if (strlen($newPwd) < 6) {
        echo json_encode(['error' => 'Пароль должен быть не менее 6 символов']); exit;
    }

    // Получить текущий хэш
    $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = :id");
    $stmt->execute([':id' => $userId]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($currentPwd, $user['password_hash'])) {
        echo json_encode(['error' => 'Текущий пароль неверен']); exit;
    }

    $newHash = password_hash($newPwd, PASSWORD_BCRYPT);
    $pdo->prepare("UPDATE users SET password_hash = :hash WHERE id = :id")
        ->execute([':hash' => $newHash, ':id' => $userId]);

    echo json_encode(['success' => true, 'message' => 'Пароль успешно изменён']);
    exit;
}

// ── Отправить код сброса пароля ───────────────────────────
if ($action === 'forgot_password') {
    $email = trim($data['email'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['error' => 'Неверный формат email']); exit;
    }

    // Автоматически добавляем колонки если их нет
    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS reset_code VARCHAR(6) DEFAULT NULL");
        $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS reset_expires DATETIME DEFAULT NULL");
    } catch (Exception $e) { /* уже существуют */ }

    $stmt = $pdo->prepare("SELECT id, name FROM users WHERE email = :email");
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();

    if (!$user) {
        // Не раскрываем что email не зарегистрирован
        echo json_encode(['success' => true, 'demo_code' => '000000', 'message' => 'Если email зарегистрирован — код отправлен']);
        exit;
    }

    // Генерируем 6-значный код, TTL 30 минут (с запасом на разницу часовых поясов)
    $code    = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $expires = date('Y-m-d H:i:s', time() + 1800); // 30 минут

    $pdo->prepare(
        "UPDATE users SET reset_code = :code, reset_expires = :exp WHERE id = :id"
    )->execute([':code' => $code, ':exp' => $expires, ':id' => $user['id']]);

    // Проверяем что код сохранился
    $check = $pdo->prepare("SELECT reset_code FROM users WHERE id = :id");
    $check->execute([':id' => $user['id']]);
    $saved = $check->fetch()['reset_code'];

    if ($saved !== $code) {
        echo json_encode(['error' => 'Ошибка сохранения кода. Добавь колонки reset_code и reset_expires в таблицу users']); exit;
    }

    echo json_encode([
        'success'    => true,
        'demo_code'  => $code,
        'message'    => 'Код отправлен на ' . $email,
        'expires_in' => 300,
    ]);
    exit;
}

// ── Подтвердить код и установить новый пароль ─────────────
if ($action === 'reset_password') {
    $email  = trim($data['email']    ?? '');
    $code   = trim($data['code']     ?? '');
    $newPwd = trim($data['password'] ?? '');

    if (!$email || !$code || !$newPwd) {
        echo json_encode(['error' => 'Заполните все поля']); exit;
    }
    if (strlen($newPwd) < 6) {
        echo json_encode(['error' => 'Пароль не менее 6 символов']); exit;
    }

    // Ищем пользователя только по email и коду (без проверки времени в SQL)
    $stmt = $pdo->prepare(
        "SELECT id, reset_code, reset_expires FROM users WHERE email = :email"
    );
    $stmt->execute([':email' => $email]);
    $row = $stmt->fetch();

    if (!$row) {
        echo json_encode(['error' => 'Email не найден в системе']); exit;
    }
    if (!$row['reset_code']) {
        echo json_encode(['error' => 'Код не был отправлен. Нажмите «Назад» и запросите снова.']); exit;
    }
    if ($row['reset_code'] !== $code) {
        echo json_encode(['error' => 'Неверный код. Проверьте демо-код на экране.']); exit;
    }
    // Проверяем TTL в PHP (избегаем проблем с часовым поясом MySQL)
    if ($row['reset_expires'] && strtotime($row['reset_expires']) < time()) {
        echo json_encode(['error' => 'Код устарел. Нажмите «Назад» и запросите новый.']); exit;
    }
    $user = $row;

    $newHash = password_hash($newPwd, PASSWORD_BCRYPT);
    $pdo->prepare(
        "UPDATE users SET password_hash = :hash, reset_code = NULL, reset_expires = NULL WHERE id = :id"
    )->execute([':hash' => $newHash, ':id' => $user['id']]);

    echo json_encode(['success' => true, 'message' => 'Пароль успешно изменён!']);
    exit;
}

echo json_encode(['error' => 'Неизвестное действие']);