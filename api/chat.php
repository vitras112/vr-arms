<?php
// api/chat.php — чат между пользователями и администратором
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

require_once __DIR__ . '/db.php';

$method  = $_SERVER['REQUEST_METHOD'];
$action  = $_GET['action'] ?? 'get';
$user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;

// ── Получить сообщения пользователя ──────────────────────
if ($method === 'GET' && $action === 'get') {
    if (!$user_id) {
        echo json_encode([]); exit;
    }

    $stmt = $pdo->prepare(
        "SELECT id, user_id, from_admin, message, is_read,
                DATE_FORMAT(created_at, '%H:%i') AS time,
                created_at
         FROM chat_messages
         WHERE user_id = :uid
         ORDER BY created_at ASC"
    );
    $stmt->execute([':uid' => $user_id]);
    $msgs = $stmt->fetchAll();

    // Помечаем сообщения от админа как прочитанные
    $pdo->prepare(
        "UPDATE chat_messages SET is_read = 1
         WHERE user_id = :uid AND from_admin = 1 AND is_read = 0"
    )->execute([':uid' => $user_id]);

    echo json_encode($msgs, JSON_UNESCAPED_UNICODE);
    exit;
}

// ── Список диалогов для админа ────────────────────────────
if ($method === 'GET' && $action === 'dialogs') {
    $stmt = $pdo->query(
        "SELECT
            u.id,
            u.name,
            u.email,
            COUNT(cm.id)                                    AS total,
            SUM(cm.from_admin = 0 AND cm.is_read = 0)      AS unread,
            (SELECT message
             FROM chat_messages
             WHERE user_id = u.id
             ORDER BY created_at DESC LIMIT 1)              AS last_msg,
            (SELECT created_at
             FROM chat_messages
             WHERE user_id = u.id
             ORDER BY created_at DESC LIMIT 1)              AS last_time
         FROM users u
         INNER JOIN chat_messages cm ON cm.user_id = u.id
         GROUP BY u.id
         ORDER BY last_time DESC"
    );
    echo json_encode($stmt->fetchAll(), JSON_UNESCAPED_UNICODE);
    exit;
}

// ── Отправить сообщение ───────────────────────────────────
if ($method === 'POST' && $action === 'send') {
    $data      = json_decode(file_get_contents('php://input'), true);
    $uid       = (int)($data['user_id']    ?? 0);
    $msg       = trim($data['message']     ?? '');
    $fromAdmin = (int)($data['from_admin'] ?? 0);

    if (!$uid) {
        echo json_encode(['error' => 'Нет user_id — войдите в аккаунт']); exit;
    }
    if (empty($msg)) {
        echo json_encode(['error' => 'Пустое сообщение']); exit;
    }
    if (mb_strlen($msg) > 2000) {
        echo json_encode(['error' => 'Сообщение слишком длинное']); exit;
    }

    // Проверяем что пользователь существует
    $stmt = $pdo->prepare("SELECT id FROM users WHERE id = :id");
    $stmt->execute([':id' => $uid]);
    if (!$stmt->fetch()) {
        echo json_encode(['error' => 'Пользователь не найден']); exit;
    }

    $stmt = $pdo->prepare(
        "INSERT INTO chat_messages (user_id, from_admin, message)
         VALUES (:uid, :fa, :msg)"
    );
    $stmt->execute([
        ':uid' => $uid,
        ':fa'  => $fromAdmin,
        ':msg' => htmlspecialchars($msg, ENT_QUOTES, 'UTF-8'),
    ]);

    echo json_encode([
        'success' => true,
        'id'      => (int)$pdo->lastInsertId(),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ── Количество непрочитанных ──────────────────────────────
if ($method === 'GET' && $action === 'unread') {
    if ($user_id) {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM chat_messages
             WHERE user_id = :uid AND from_admin = 1 AND is_read = 0"
        );
        $stmt->execute([':uid' => $user_id]);
    } else {
        $stmt = $pdo->query(
            "SELECT COUNT(*) FROM chat_messages
             WHERE from_admin = 0 AND is_read = 0"
        );
    }
    echo json_encode(['unread' => (int)$stmt->fetchColumn()]);
    exit;
}

// ── Пометить прочитанными (для админа) ───────────────────
if ($method === 'POST' && $action === 'read') {
    $data = json_decode(file_get_contents('php://input'), true);
    $uid  = (int)($data['user_id'] ?? 0);
    if ($uid) {
        $pdo->prepare(
            "UPDATE chat_messages SET is_read = 1
             WHERE user_id = :uid AND from_admin = 0 AND is_read = 0"
        )->execute([':uid' => $uid]);
    }
    echo json_encode(['success' => true]);
    exit;
}

echo json_encode(['error' => 'Неизвестное действие']);