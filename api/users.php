<?php
// api/users.php — пользователи + дашборд
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

require_once __DIR__ . '/db.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

// ── Дашборд-статистика ────────────────────────────────────────
if ($action === 'dashboard') {
    $revenue  = (float)$pdo->query(
        "SELECT COALESCE(SUM(total), 0) FROM orders WHERE status != 'cancelled'"
    )->fetchColumn();

    $ordersN  = (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
    $usersN   = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user'")->fetchColumn();
    $prodsN   = (int)$pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();

    // График по месяцам текущего года
    $chart = $pdo->query(
        "SELECT month, CAST(revenue AS DECIMAL(12,2)) AS revenue
         FROM stats_monthly
         WHERE year = YEAR(NOW())
         ORDER BY month ASC"
    )->fetchAll();

    echo json_encode([
        'revenue'  => $revenue,
        'orders'   => $ordersN,
        'users'    => $usersN,
        'products' => $prodsN,
        'chart'    => $chart,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

switch ($method) {

    // Список пользователей с количеством заказов и суммой
    case 'GET':
        $id = isset($_GET['id']) ? (int)$_GET['id'] : null;
        if ($id) {
            $stmt = $pdo->prepare("SELECT id, name, email, role, status, created_at FROM users WHERE id = :id");
            $stmt->execute([':id' => $id]);
            echo json_encode($stmt->fetch(), JSON_UNESCAPED_UNICODE);
        } else {
            $stmt = $pdo->query(
                "SELECT u.id, u.name, u.email, u.role, u.status, u.created_at,
                        COUNT(o.id)                AS orders_count,
                        COALESCE(SUM(CASE WHEN o.status != 'cancelled' THEN o.total ELSE 0 END), 0) AS spent
                 FROM users u
                 LEFT JOIN orders o ON o.user_id = u.id
                 WHERE u.role = 'user'
                 GROUP BY u.id
                 ORDER BY u.created_at DESC"
            );
            echo json_encode($stmt->fetchAll(), JSON_UNESCAPED_UNICODE);
        }
        break;

    // Удалить пользователя
    case 'DELETE':
        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        if (!$id) { echo json_encode(['error' => 'Нет id']); break; }
        $pdo->prepare("DELETE FROM users WHERE id = :id AND role = 'user'")
            ->execute([':id' => $id]);
        echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
        break;

    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
}