<?php
// api/orders.php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

require_once __DIR__ . '/db.php';

$method  = $_SERVER['REQUEST_METHOD'];
$user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : null;

switch ($method) {

    
    case 'GET':
        if ($user_id) {
            $stmt = $pdo->prepare(
                "SELECT o.*,
                        GROUP_CONCAT(oi.name ORDER BY oi.id SEPARATOR ', ') AS items
                 FROM orders o
                 LEFT JOIN order_items oi ON oi.order_id = o.id
                 WHERE o.user_id = :uid
                 GROUP BY o.id
                 ORDER BY o.created_at DESC"
            );
            $stmt->execute([':uid' => $user_id]);
        } else {
            
            $stmt = $pdo->query(
                "SELECT o.*,
                        u.name  AS user_name,
                        u.email AS user_email,
                        GROUP_CONCAT(oi.name ORDER BY oi.id SEPARATOR ', ') AS items
                 FROM orders o
                 LEFT JOIN users u       ON u.id = o.user_id
                 LEFT JOIN order_items oi ON oi.order_id = o.id
                 GROUP BY o.id
                 ORDER BY o.created_at DESC"
            );
        }
        echo json_encode($stmt->fetchAll(), JSON_UNESCAPED_UNICODE);
        break;

    // Создать заказ
    case 'POST':
        $data  = json_decode(file_get_contents('php://input'), true);
        $uid   = (int)($data['user_id'] ?? 0);
        $total = (float)($data['total'] ?? 0);
        $items = $data['items'] ?? [];

        if (!$uid || !$total || empty($items)) {
            echo json_encode(['error' => 'Неверные данные заказа']); break;
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare("INSERT INTO orders (user_id, status, total) VALUES (:uid, 'new', :total)")
                ->execute([':uid' => $uid, ':total' => $total]);
            $orderId = (int)$pdo->lastInsertId();

            $si = $pdo->prepare(
                "INSERT INTO order_items (order_id, product_id, name, qty, price)
                 VALUES (:oid, :pid, :name, :qty, :price)"
            );
            foreach ($items as $item) {
                $si->execute([
                    ':oid'   => $orderId,
                    ':pid'   => (int)($item['id']    ?? 0),
                    ':name'  => htmlspecialchars($item['name'] ?? ''),
                    ':qty'   => (int)($item['qty']   ?? 1),
                    ':price' => (float)($item['price'] ?? 0),
                ]);
                // Уменьшить остаток
                $pdo->prepare(
                    "UPDATE products SET stock = GREATEST(0, stock - :qty) WHERE id = :id"
                )->execute([':qty' => (int)($item['qty'] ?? 1), ':id' => (int)($item['id'] ?? 0)]);
            }

            // Обновить статистику текущего месяца
            $m = (int)date('n'); $y = (int)date('Y');
            $pdo->prepare(
                "INSERT INTO stats_monthly (month, year, revenue) VALUES (:m, :y, :r)
                 ON DUPLICATE KEY UPDATE revenue = revenue + :r2"
            )->execute([':m' => $m, ':y' => $y, ':r' => $total, ':r2' => $total]);

            $pdo->commit();
            echo json_encode(['success' => true, 'order_id' => $orderId], JSON_UNESCAPED_UNICODE);
        } catch (Exception $e) {
            $pdo->rollBack();
            echo json_encode(['error' => 'Ошибка создания заказа: ' . $e->getMessage()]);
        }
        break;

    // Изменить статус (admin)
    case 'PUT':
        $data    = json_decode(file_get_contents('php://input'), true);
        $oid     = (int)($data['id']     ?? 0);
        $status  = $data['status']       ?? '';
        $allowed = ['new','processing','shipping','delivered','cancelled'];

        if (!$oid || !in_array($status, $allowed, true)) {
            echo json_encode(['error' => 'Неверные данные']); break;
        }
        $pdo->prepare("UPDATE orders SET status = :s WHERE id = :id")
            ->execute([':s' => $status, ':id' => $oid]);
        echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
        break;

    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
}