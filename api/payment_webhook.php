<?php
/**
 * api/payment_webhook.php — Webhook уведомления от ЮKassa
 *
 * Настрой в личном кабинете ЮKassa:
 * URL уведомлений → https://yoursite.ru/vr-arms/api/payment_webhook.php
 * События: payment.succeeded, payment.canceled, refund.succeeded
 */

require_once __DIR__ . '/db.php';

// Логируем все входящие уведомления
$logFile = __DIR__ . '/../logs/webhook.log';
if (!is_dir(dirname($logFile))) mkdir(dirname($logFile), 0755, true);

$raw  = file_get_contents('php://input');
$data = json_decode($raw, true);

$logEntry = date('Y-m-d H:i:s') . ' | ' . $_SERVER['REMOTE_ADDR'] . ' | ' . $raw . "\n";
file_put_contents($logFile, $logEntry, FILE_APPEND);

// Проверяем подпись (в продакшене обязательно!)
// $signature = $_SERVER['HTTP_YOOKASSA_SIGNATURE'] ?? '';
// if (!verifySignature($raw, $signature, YOOKASSA_SECRET)) {
//     http_response_code(400); exit;
// }

if (!$data || empty($data['event'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid payload']);
    exit;
}

$event   = $data['event'];
$payment = $data['object'] ?? [];
$payId   = $payment['id']     ?? '';
$status  = $payment['status'] ?? '';
$orderId = $payment['metadata']['order_id'] ?? null;
$amount  = $payment['amount']['value']      ?? 0;

switch ($event) {

    // ── Платёж успешно проведён ───────────────────────────
    case 'payment.succeeded':
        $pdo->prepare(
            "UPDATE payments SET status='succeeded', updated_at=NOW() WHERE payment_id=:pid"
        )->execute([':pid' => $payId]);

        if ($orderId) {
            $pdo->prepare(
                "UPDATE orders SET status='processing' WHERE id=:id"
            )->execute([':id' => (int)$orderId]);

            // Уведомление покупателю (здесь можно добавить email)
            logEvent('PAYMENT_SUCCESS', "Заказ #{$orderId}, сумма {$amount} руб., payment_id: {$payId}");
        }
        break;

    // ── Платёж отменён ───────────────────────────────────
    case 'payment.canceled':
        $pdo->prepare(
            "UPDATE payments SET status='cancelled', updated_at=NOW() WHERE payment_id=:pid"
        )->execute([':pid' => $payId]);

        if ($orderId) {
            $pdo->prepare(
                "UPDATE orders SET status='cancelled' WHERE id=:id"
            )->execute([':id' => (int)$orderId]);

            logEvent('PAYMENT_CANCELLED', "Заказ #{$orderId}, payment_id: {$payId}");
        }
        break;

    // ── Возврат успешен ───────────────────────────────────
    case 'refund.succeeded':
        $refundAmount = $payment['amount']['value'] ?? 0;
        logEvent('REFUND_SUCCESS', "Возврат {$refundAmount} руб. по payment_id: {$payId}");
        if ($orderId) {
            $pdo->prepare(
                "UPDATE orders SET status='cancelled' WHERE id=:id"
            )->execute([':id' => (int)$orderId]);
        }
        break;

    default:
        logEvent('UNKNOWN_EVENT', $event);
}

// ЮKassa ожидает 200 OK
http_response_code(200);
echo json_encode(['status' => 'ok']);

function logEvent(string $type, string $msg): void {
    global $logFile;
    file_put_contents($logFile, date('Y-m-d H:i:s') . " [{$type}] {$msg}\n", FILE_APPEND);
}
