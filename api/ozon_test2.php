<?php
header('Content-Type: text/html; charset=utf-8');
echo "<style>body{font-family:monospace;background:#0a0b0f;color:#e8ecf5;padding:24px}.ok{color:#10b981}.err{color:#ef4444}pre{background:#1a1f2e;padding:12px;border-radius:8px;overflow-x:auto;white-space:pre-wrap}</style>";
echo "<h2 style='color:#e63946'>Поиск рабочих эндпоинтов Ozon</h2>";

$CLIENT_ID = '2431704';
$API_KEY   = ''; // ← вставь полный токен

// Читаем из ozon.php
$src = file_get_contents(__DIR__ . '/ozon.php');
if (preg_match('/\$OZON_API_KEY\s*=\s*[\'"]([^\'"]+)[\'"]/', $src, $m)) $API_KEY = $m[1];

echo "<pre>Client-Id: $CLIENT_ID\nApi-Key: " . substr($API_KEY,0,8) . "****</pre>";

function test(string $url, string $cid, string $key, array $body, string $label): void {
    echo "<h3>$label</h3><pre>$url</pre>";
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER=>true, CURLOPT_POST=>true,
        CURLOPT_POSTFIELDS=>json_encode($body),
        CURLOPT_HTTPHEADER=>['Content-Type: application/json',"Client-Id: $cid","Api-Key: $key"],
        CURLOPT_TIMEOUT=>10, CURLOPT_SSL_VERIFYPEER=>false,
    ]);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $c = $code===200?'ok':'err';
    $i = $code===200?'✅':'❌';
    echo "<p class='$c'>$i HTTP $code</p>";
    if ($code===200) echo "<pre>".htmlspecialchars(substr($res,0,600))."</pre>";
}

$b = 'https://api-seller.ozon.ru';
$ids = [1249801293, 1249801833, 1249808270, 1249812252, 1254617847];

// Тестируем все известные эндпоинты деталей товаров
test("$b/v2/product/info/list", $CLIENT_ID,$API_KEY,['product_id'=>$ids],'v2/product/info/list');
test("$b/v3/product/info/list", $CLIENT_ID,$API_KEY,['product_id'=>$ids],'v3/product/info/list');
test("$b/v1/product/info",     $CLIENT_ID,$API_KEY,['product_id'=>$ids[0]],'v1/product/info (один товар)');
test("$b/v2/product/info",     $CLIENT_ID,$API_KEY,['product_id'=>$ids[0]],'v2/product/info (один товар)');

// Цены
test("$b/v4/product/info/prices",$CLIENT_ID,$API_KEY,['filter'=>['product_id'=>$ids,'visibility'=>'ALL'],'limit'=>10],'v4/product/info/prices');
test("$b/v5/product/info/prices",$CLIENT_ID,$API_KEY,['filter'=>['product_id'=>$ids,'visibility'=>'ALL'],'limit'=>10],'v5/product/info/prices');

// Остатки
test("$b/v3/product/info/stocks",$CLIENT_ID,$API_KEY,['filter'=>['product_id'=>$ids,'visibility'=>'ALL'],'last_id'=>'','limit'=>10],'v3/product/info/stocks');
test("$b/v4/product/info/stocks",$CLIENT_ID,$API_KEY,['filter'=>['product_id'=>$ids,'visibility'=>'ALL'],'last_id'=>'','limit'=>10],'v4/product/info/stocks');

echo "<p class='err'>Удали ozon_test2.php после проверки!</p>";
