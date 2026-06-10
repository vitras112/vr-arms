<?php
/**
 * test.php — диагностика
 * Открой: http://localhost/vr-arms/test.php
 * После проверки УДАЛИ этот файл
 */

error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<style>body{font-family:monospace;padding:20px;background:#0a0b0f;color:#e8ecf5} .ok{color:#10b981} .err{color:#ef4444} .warn{color:#f59e0b} table{border-collapse:collapse;margin:10px 0} td,th{border:1px solid #333;padding:8px 12px} th{background:#1a1f2e}</style>";
echo "<h2 style='color:#e63946'>VR-Arms — Диагностика</h2>";

// 1. Проверка PHP
echo "<h3>1. PHP</h3>";
echo "<p class='ok'>✅ PHP работает: " . phpversion() . "</p>";

// 2. Проверка подключения к БД
echo "<h3>2. База данных</h3>";
$DB_HOST = 'localhost';
$DB_NAME = 'vrarms_db';
$DB_USER = 'root';
$DB_PASS = '';

try {
    $pdo = new PDO(
        "mysql:host={$DB_HOST};dbname={$DB_NAME};charset=utf8mb4",
        $DB_USER, $DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
    echo "<p class='ok'>✅ Подключение к MySQL успешно</p>";
} catch (PDOException $e) {
    echo "<p class='err'>❌ Ошибка подключения: " . $e->getMessage() . "</p>";
    echo "<p class='warn'>Убедись что MySQL запущен в XAMPP Control Panel</p>";
    die();
}

// 3. Проверка таблиц
echo "<h3>3. Таблицы</h3>";
$tables = ['products','users','orders','order_items','stats_monthly'];
foreach ($tables as $t) {
    try {
        $count = $pdo->query("SELECT COUNT(*) FROM {$t}")->fetchColumn();
        echo "<p class='ok'>✅ {$t}: {$count} записей</p>";
    } catch (Exception $e) {
        echo "<p class='err'>❌ {$t}: таблица не найдена — " . $e->getMessage() . "</p>";
        echo "<p class='warn'>Запусти vrarms_db.sql в phpMyAdmin</p>";
    }
}

// 4. Товары
echo "<h3>4. Товары в БД</h3>";
try {
    $products = $pdo->query("SELECT id, name, category, price, stock FROM products")->fetchAll();
    if ($products) {
        echo "<table><tr><th>ID</th><th>Название</th><th>Категория</th><th>Цена</th><th>Остаток</th></tr>";
        foreach ($products as $p) {
            echo "<tr><td>{$p['id']}</td><td>" . mb_substr($p['name'],0,40) . "…</td><td>{$p['category']}</td><td>{$p['price']} ₽</td><td>{$p['stock']}</td></tr>";
        }
        echo "</table>";
    } else {
        echo "<p class='warn'>⚠️ Таблица пуста — запусти vrarms_db.sql</p>";
    }
} catch(Exception $e) { echo "<p class='err'>❌ " . $e->getMessage() . "</p>"; }

// 5. Пользователи
echo "<h3>5. Пользователи</h3>";
try {
    $users = $pdo->query("SELECT id, name, email, role, status FROM users")->fetchAll();
    if ($users) {
        echo "<table><tr><th>ID</th><th>Имя</th><th>Email</th><th>Роль</th><th>Статус</th></tr>";
        foreach ($users as $u) {
            echo "<tr><td>{$u['id']}</td><td>{$u['name']}</td><td>{$u['email']}</td><td>{$u['role']}</td><td>{$u['status']}</td></tr>";
        }
        echo "</table>";
    } else {
        echo "<p class='warn'>⚠️ Нет пользователей — запусти fix_passwords.php</p>";
    }
} catch(Exception $e) { echo "<p class='err'>❌ " . $e->getMessage() . "</p>"; }

// 6. Заказы
echo "<h3>6. Заказы</h3>";
try {
    $orders = $pdo->query("SELECT o.id, u.name as uname, o.status, o.total, o.created_at FROM orders o LEFT JOIN users u ON u.id=o.user_id")->fetchAll();
    if ($orders) {
        echo "<table><tr><th>ID</th><th>Пользователь</th><th>Статус</th><th>Сумма</th><th>Дата</th></tr>";
        foreach ($orders as $o) {
            echo "<tr><td>{$o['id']}</td><td>{$o['uname']}</td><td>{$o['status']}</td><td>{$o['total']} ₽</td><td>{$o['created_at']}</td></tr>";
        }
        echo "</table>";
    } else {
        echo "<p class='warn'>⚠️ Заказов нет</p>";
    }
} catch(Exception $e) { echo "<p class='err'>❌ " . $e->getMessage() . "</p>"; }

// 7. Тест API напрямую
echo "<h3>7. Прямой тест API</h3>";
$apiFiles = [
    'api/db.php'       => 'Подключение к БД',
    'api/products.php' => 'API товаров',
    'api/login.php'    => 'API авторизации',
    'api/orders.php'   => 'API заказов',
    'api/users.php'    => 'API пользователей',
    'api/register.php' => 'API регистрации',
];
foreach ($apiFiles as $file => $label) {
    $path = __DIR__ . '/' . $file;
    if (file_exists($path)) {
        echo "<p class='ok'>✅ {$label} ({$file})</p>";
    } else {
        echo "<p class='err'>❌ Файл не найден: {$file}</p>";
    }
}

// 8. Тест запроса к products.php
echo "<h3>8. Тест products.php</h3>";
$url = 'http://localhost/vr-arms/api/products.php';
$ctx = stream_context_create(['http'=>['timeout'=>5]]);
$resp = @file_get_contents($url, false, $ctx);
if ($resp === false) {
    echo "<p class='err'>❌ Не удалось получить ответ от {$url}</p>";
    echo "<p class='warn'>Убедись что Apache запущен и файл существует</p>";
} else {
    $json = json_decode($resp, true);
    if (is_array($json)) {
        echo "<p class='ok'>✅ products.php вернул " . count($json) . " товаров</p>";
    } else {
        echo "<p class='err'>❌ products.php вернул не JSON: " . htmlspecialchars(substr($resp,0,200)) . "</p>";
    }
}

echo "<hr><p style='color:#7a8499'>⚠️ Удали test.php после проверки!</p>";
?>
