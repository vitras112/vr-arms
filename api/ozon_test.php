<?php
/**
 * ozon_test.php — диагностика Ozon API
 * Открой: http://localhost/vr-arms/api/ozon_test.php
 * УДАЛИ после проверки!
 */

header('Content-Type: text/html; charset=utf-8');
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<style>body{font-family:monospace;background:#0a0b0f;color:#e8ecf5;padding:24px} .ok{color:#10b981} .err{color:#ef4444} .warn{color:#f59e0b} pre{background:#1a1f2e;padding:14px;border-radius:8px;overflow-x:auto;white-space:pre-wrap;word-break:break-all}</style>";
echo "<h2 style='color:#e63946'>Диагностика Ozon API</h2>";

// ── Вставь свои ключи здесь для теста ────────────────────
$CLIENT_ID = '2431704';   // ← числовой ID
$API_KEY   = '93319fd5-770a-4153-adaf-b530a824260e';   // ← UUID токен

// Читаем из ozon.php если не заполнено выше
if (empty($CLIENT_ID) || empty($API_KEY)) {
    $ozonFile = __DIR__ . '/ozon.php';
    if (file_exists($ozonFile)) {
        $src = file_get_contents($ozonFile);
        if (preg_match('/\$OZON_CLIENT_ID\s*=\s*[\'"]([^\'"]+)[\'"]/', $src, $m)) $CLIENT_ID = $m[1];
        if (preg_match('/\$OZON_API_KEY\s*=\s*[\'"]([^\'"]+)[\'"]/', $src, $m))   $API_KEY   = $m[1];
    }
}

echo "<h3>1. Ключи</h3>";
echo "<pre>";
echo "Client-Id : " . ($CLIENT_ID ?: '❌ ПУСТО') . "\n";
echo "Api-Key   : " . (strlen($API_KEY) > 8 ? substr($API_KEY,0,8).'****' : '❌ ПУСТО') . "\n";
echo "</pre>";

if (empty($CLIENT_ID) || empty($API_KEY)) {
    echo "<p class='err'>❌ Ключи не заполнены в api/ozon.php строки 17-18!</p>";
    die();
}

echo "<h3>2. Проверка curl</h3>";
if (!function_exists('curl_init')) {
    echo "<p class='err'>❌ curl не включён. Открой php.ini → раскомментируй extension=curl → перезапусти Apache</p>";
    die();
}
echo "<p class='ok'>✅ curl доступен: " . curl_version()['version'] . "</p>";

// ── Тест разных эндпоинтов ────────────────────────────────
function testEndpoint(string $url, string $clientId, string $apiKey, array $body, string $label): void {
    echo "<h3>$label</h3>";
    echo "<pre>POST $url\nBody: " . json_encode($body, JSON_UNESCAPED_UNICODE) . "</pre>";

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($body),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Client-Id: ' . $clientId,
            'Api-Key: '   . $apiKey,
        ],
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_VERBOSE        => false,
    ]);

    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($err) {
        echo "<p class='err'>❌ cURL ошибка: $err</p>";
        return;
    }

    $color = $code === 200 ? 'ok' : ($code < 500 ? 'warn' : 'err');
    $icon  = $code === 200 ? '✅' : '❌';
    echo "<p class='$color'>$icon HTTP $code</p>";
    echo "<pre>" . htmlspecialchars(substr($res, 0, 800)) . "</pre>";
}

$base = 'https://api-seller.ozon.ru';

// Тест 1: получить информацию о продавце
testEndpoint(
    $base . '/v3/product/info/stocks',
    $CLIENT_ID, $API_KEY,
    ['filter' => ['offer_id' => [], 'product_id' => [], 'visibility' => 'ALL'], 'last_id' => '', 'limit' => 10],
    '3. Остатки товаров (v3/product/info/stocks)'
);

// Тест 2: список товаров v2
testEndpoint(
    $base . '/v2/product/list',
    $CLIENT_ID, $API_KEY,
    ['filter' => ['visibility' => 'ALL'], 'last_id' => '', 'limit' => 10],
    '4. Список товаров (v2/product/list)'
);

// Тест 3: список товаров v3
testEndpoint(
    $base . '/v3/product/list',
    $CLIENT_ID, $API_KEY,
    ['filter' => ['visibility' => 'ALL'], 'last_id' => '', 'limit' => 10],
    '5. Список товаров (v3/product/list)'
);

// Тест 4: атрибуты (простой эндпоинт для проверки ключей)
testEndpoint(
    $base . '/v1/description-category/tree',
    $CLIENT_ID, $API_KEY,
    ['language' => 'RU'],
    '6. Категории (v1/description-category/tree) — проверка ключей'
);

echo "<hr><p class='warn'>⚠️ Удали ozon_test.php после проверки!</p>";
