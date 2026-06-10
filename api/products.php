<?php
// api/products.php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

require_once __DIR__ . '/db.php';

$method = $_SERVER['REQUEST_METHOD'];
$id     = isset($_GET['id']) ? (int)$_GET['id'] : null;

switch ($method) {

    case 'GET':
        if ($id) {
            $stmt = $pdo->prepare("SELECT * FROM products WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $id]);
            $row = $stmt->fetch();
            echo json_encode($row ? $row : ['error' => 'Not found'], JSON_UNESCAPED_UNICODE);
        } else {
            $stmt = $pdo->query("SELECT * FROM products ORDER BY id ASC");
            $rows = $stmt->fetchAll();
            echo json_encode($rows, JSON_UNESCAPED_UNICODE);
        }
        break;

    case 'POST':
        $data = json_decode(file_get_contents('php://input'), true);
        if (!$data || empty($data['name']) || !isset($data['price'])) {
            echo json_encode(['error' => 'Неверные данные']); break;
        }
        $stmt = $pdo->prepare(
            "INSERT INTO products (name, category, price, old_price, image, description, rating, reviews, stock)
             VALUES (:name, :category, :price, :old_price, :image, :description, :rating, :reviews, :stock)"
        );
        $stmt->execute([
            ':name'        => htmlspecialchars($data['name']),
            ':category'    => htmlspecialchars($data['category']    ?? 'pistols'),
            ':price'       => (float)($data['price']                ?? 0),
            ':old_price'   => !empty($data['old_price'])  ? (float)$data['old_price']  : null,
            ':image'       => (strlen($data['image'] ?? '') > 500 ? '🔫' : ($data['image'] ?? '🔫')),
            ':description' => htmlspecialchars($data['description'] ?? ''),
            ':rating'      => (float)($data['rating']     ?? 4.5),
            ':reviews'     => (int)($data['reviews']      ?? 0),
            ':stock'       => (int)($data['stock']        ?? 10),
        ]);
        echo json_encode(['success' => true, 'id' => (int)$pdo->lastInsertId()], JSON_UNESCAPED_UNICODE);
        break;

    case 'PUT':
        $data = json_decode(file_get_contents('php://input'), true);
        $pid  = (int)($data['id'] ?? $id ?? 0);
        if (!$pid || !$data) { echo json_encode(['error' => 'Нет данных']); break; }
        $stmt = $pdo->prepare(
            "UPDATE products SET
               name        = :name,
               category    = :category,
               price       = :price,
               old_price   = :old_price,
               image       = :image,
               description = :description,
               stock       = :stock
             WHERE id = :id"
        );
        $stmt->execute([
            ':id'          => $pid,
            ':name'        => htmlspecialchars($data['name']        ?? ''),
            ':category'    => htmlspecialchars($data['category']    ?? 'pistols'),
            ':price'       => (float)($data['price']                ?? 0),
            ':old_price'   => !empty($data['old_price'])  ? (float)$data['old_price']  : null,
            ':image'       => (strlen($data['image'] ?? '') > 500 ? '🔫' : ($data['image'] ?? '🔫')),
            ':description' => htmlspecialchars($data['description'] ?? ''),
            ':stock'       => (int)($data['stock']        ?? 10),
        ]);
        echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
        break;

    case 'DELETE':
        if (!$id) { echo json_encode(['error' => 'Нет id']); break; }
        $pdo->prepare("DELETE FROM products WHERE id = :id")->execute([':id' => $id]);
        echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
        break;

    default:
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
}