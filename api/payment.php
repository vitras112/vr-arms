<?php
/**
 * api/payment.php — Интеграция с платёжным API ЮKassa
 *
 * Документация ЮKassa: https://yookassa.ru/developers/api
 *
 * НАСТРОЙКА:
 * 1. Зарегистрируйся на https://yookassa.ru
 * 2. В личном кабинете получи shopId и secretKey
 * 3. Вставь их ниже
 * 4. Настрой webhook URL: https://yoursite.ru/vr-arms/api/payment_webhook.php
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

require_once __DIR__ . '/db.php';

// ── НАСТРОЙКИ ЮKASSA ──────────────────────────────────────
define('YOOKASSA_SHOP_ID',  '123456');           // Замени на свой shopId
define('YOOKASSA_SECRET',   'test_secret_key');  // Замени на свой secretKey
define('YOOKASSA_API_URL',  'https://api.yookassa.ru/v3/payments');
define('RETURN_URL',        'http://localhost/vr-arms/index.html?payment=success');

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// ── СОЗДАТЬ ПЛАТЁЖ ────────────────────────────────────────
if ($method === 'POST' && $action === 'create') {
    $data     = json_decode(file_get_contents('php://input'), true);
    $orderId  = (int)($data['order_id'] ?? 0);
    $amount   = (float)($data['amount'] ?? 0);
    $method   = $data['payment_method'] ?? 'bank_card';

    if (!$orderId || $amount <= 0) {
        echo json_encode(['error' => 'Неверные данные']); exit;
    }

    // Проверяем заказ в БД
    $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = :id");
    $stmt->execute([':id' => $orderId]);
    $order = $stmt->fetch();
    if (!$order) {
        echo json_encode(['error' => 'Заказ не найден']); exit;
    }

    // ── РЕЖИМ СИМУЛЯЦИИ (без реального API) ──────────────
    // В продакшене замени на реальный запрос к ЮKassa ниже
    $isSimulation = true; // false — реальный API

    if ($isSimulation) {
        $paymentId = 'sim_' . uniqid();

        // Сохраняем платёж в БД
        $pdo->prepare(
            "INSERT INTO payments (order_id, payment_id, amount, status, payment_method, created_at)
             VALUES (:oid, :pid, :amount, 'pending', :method, NOW())
             ON DUPLICATE KEY UPDATE payment_id=:pid2, status='pending'"
        )->execute([
            ':oid'    => $orderId,
            ':pid'    => $paymentId,
            ':pid2'   => $paymentId,
            ':amount' => $amount,
            ':method' => $method,
        ]);

        // Симулируем ответ ЮKassa
        echo json_encode([
            'success'        => true,
            'payment_id'     => $paymentId,
            'status'         => 'pending',
            'simulation'     => true,
            'confirmation_url' => RETURN_URL . '&order_id=' . $orderId . '&payment_id=' . $paymentId,
            'amount'         => $amount,
            'message'        => 'Симуляция: платёж создан. В продакшене здесь будет редирект на страницу оплаты ЮKassa.',
        ]);
        exit;
    }

    // ── РЕАЛЬНЫЙ ЗАПРОС К ЮKASSA API ──────────────────────
    $idempotenceKey = uniqid('order_' . $orderId . '_', true);

    $payload = [
        'amount'       => ['value' => number_format($amount, 2, '.', ''), 'currency' => 'RUB'],
        'capture'      => true,
        'confirmation' => ['type' => 'redirect', 'return_url' => RETURN_URL . '&order_id=' . $orderId],
        'description'  => 'Заказ №' . $orderId . ' в магазине VR-Arms',
        'metadata'     => ['order_id' => $orderId],
    ];

    $ch = curl_init(YOOKASSA_API_URL);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Idempotence-Key: ' . $idempotenceKey,
        ],
        CURLOPT_USERPWD        => YOOKASSA_SHOP_ID . ':' . YOOKASSA_SECRET,
        CURLOPT_TIMEOUT        => 30,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $result = json_decode($response, true);

    if ($httpCode !== 200 || empty($result['id'])) {
        echo json_encode(['error' => 'Ошибка ЮKassa: ' . ($result['description'] ?? $response)]);
        exit;
    }

    // Сохраняем платёж
    $pdo->prepare(
        "INSERT INTO payments (order_id, payment_id, amount, status, payment_method, created_at)
         VALUES (:oid, :pid, :amount, :status, :method, NOW())"
    )->execute([
        ':oid'    => $orderId,
        ':pid'    => $result['id'],
        ':amount' => $amount,
        ':status' => $result['status'],
        ':method' => $method,
    ]);

    echo json_encode([
        'success'          => true,
        'payment_id'       => $result['id'],
        'status'           => $result['status'],
        'confirmation_url' => $result['confirmation']['confirmation_url'] ?? '',
    ]);
    exit;
}

// ── ПРОВЕРИТЬ СТАТУС ПЛАТЕЖА ──────────────────────────────
if ($method === 'GET' && $action === 'status') {
    $paymentId = $_GET['payment_id'] ?? '';
    if (!$paymentId) { echo json_encode(['error' => 'Нет payment_id']); exit; }

    // Проверяем в своей БД
    $stmt = $pdo->prepare(
        "SELECT p.*, o.status AS order_status
         FROM payments p
         LEFT JOIN orders o ON o.id = p.order_id
         WHERE p.payment_id = :pid"
    );
    $stmt->execute([':pid' => $paymentId]);
    $payment = $stmt->fetch();

    if (!$payment) {
        echo json_encode(['error' => 'Платёж не найден']); exit;
    }

    // Симуляция: после 3 секунд считаем платёж успешным
    if (str_starts_with($paymentId, 'sim_')) {
        $createdAt = strtotime($payment['created_at']);
        $elapsed   = time() - $createdAt;
        $simStatus = $elapsed > 3 ? 'succeeded' : 'pending';

        // Обновляем статус если изменился
        if ($simStatus === 'succeeded' && $payment['status'] !== 'succeeded') {
            $pdo->prepare("UPDATE payments SET status='succeeded' WHERE payment_id=:pid")
                ->execute([':pid' => $paymentId]);
            $pdo->prepare("UPDATE orders SET status='processing' WHERE id=:id")
                ->execute([':id' => $payment['order_id']]);
        }

        echo json_encode([
            'payment_id'  => $paymentId,
            'status'      => $simStatus,
            'amount'      => $payment['amount'],
            'order_id'    => $payment['order_id'],
            'order_status'=> $simStatus === 'succeeded' ? 'processing' : $payment['order_status'],
            'simulation'  => true,
        ]);
        exit;
    }

    // Реальная проверка через ЮKassa API
    $ch = curl_init(YOOKASSA_API_URL . '/' . $paymentId);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_USERPWD        => YOOKASSA_SHOP_ID . ':' . YOOKASSA_SECRET,
        CURLOPT_TIMEOUT        => 10,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);
    $result = json_decode($response, true);

    if (!empty($result['status'])) {
        // Обновляем статус в БД
        $pdo->prepare("UPDATE payments SET status=:s WHERE payment_id=:pid")
            ->execute([':s' => $result['status'], ':pid' => $paymentId]);

        if ($result['status'] === 'succeeded') {
            $pdo->prepare("UPDATE orders SET status='processing' WHERE id=:id")
                ->execute([':id' => $payment['order_id']]);
        }
    }

    echo json_encode([
        'payment_id'  => $paymentId,
        'status'      => $result['status']      ?? $payment['status'],
        'amount'      => $result['amount']['value'] ?? $payment['amount'],
        'order_id'    => $payment['order_id'],
        'order_status'=> $payment['order_status'],
    ]);
    exit;
}

// ── ИСТОРИЯ ПЛАТЕЖЕЙ (для админа) ────────────────────────
if ($method === 'GET' && $action === 'list') {
    $stmt = $pdo->query(
        "SELECT p.*, o.total AS order_total, u.name AS user_name
         FROM payments p
         LEFT JOIN orders o ON o.id = p.order_id
         LEFT JOIN users u ON u.id = o.user_id
         ORDER BY p.created_at DESC
         LIMIT 50"
    );
    echo json_encode($stmt->fetchAll(), JSON_UNESCAPED_UNICODE);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Неверный запрос']);
