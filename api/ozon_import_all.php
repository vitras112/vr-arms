<?php
/**
 * ozon_import_all.php — импортировать ВСЕ товары с Ozon в БД одним запросом
 * Открой: http://localhost/vr-arms/api/ozon_import_all.php
 * УДАЛИ после использования!
 */

header('Content-Type: text/html; charset=utf-8');
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<style>
  body{font-family:'Segoe UI',sans-serif;background:#0a0b0f;color:#e8ecf5;padding:32px;max-width:900px;margin:0 auto}
  h1{color:#e63946} h3{color:#f59e0b;margin-top:24px}
  .ok{color:#10b981} .err{color:#ef4444} .warn{color:#f59e0b}
  .card{background:#12151c;border:1px solid rgba(255,255,255,.07);border-radius:12px;padding:16px;margin:8px 0;display:flex;align-items:center;gap:16px}
  .card img{width:60px;height:60px;object-fit:cover;border-radius:8px;flex-shrink:0}
  .card .info{flex:1}
  .card .name{font-weight:700;font-size:14px;margin-bottom:4px}
  .card .meta{color:#7a8499;font-size:12px}
  .card .price{font-weight:800;color:#e63946;font-size:16px;white-space:nowrap}
  .badge{display:inline-block;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:600}
  .badge-ok{background:#10b98122;color:#10b981}
  .badge-warn{background:#f59e0b22;color:#f59e0b}
  .summary{background:#1a1f2e;border-radius:12px;padding:20px;margin:20px 0;font-size:15px}
</style>";

echo "<h1>🟠 Импорт всех товаров с Ozon</h1>";

require_once __DIR__ . '/db.php';

// ── Запрос к Ozon ─────────────────────────────────────────
$CLIENT_ID = '2431704';
$API_KEY   = '93319fd5-770a-4153-adaf-b530a824260e'; // ← вставь полный токен (читается из ozon.php)

// Автоматически читаем из ozon.php
$src = file_get_contents(__DIR__ . '/ozon.php');
if (preg_match('/\$OZON_API_KEY\s*=\s*[\'"]([^\'"]+)[\'"]/', $src, $m)) $API_KEY = $m[1];

if (empty($API_KEY)) {
    echo "<p class='err'>❌ Не найден API ключ в ozon.php</p>"; die();
}

echo "<p>Client-Id: <strong>$CLIENT_ID</strong> | Api-Key: <strong>" . substr($API_KEY,0,8) . "****</strong></p>";

function ozReq(string $url, string $cid, string $key, array $body): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER=>true, CURLOPT_POST=>true,
        CURLOPT_POSTFIELDS=>json_encode($body),
        CURLOPT_HTTPHEADER=>['Content-Type: application/json',"Client-Id: $cid","Api-Key: $key"],
        CURLOPT_TIMEOUT=>20, CURLOPT_SSL_VERIFYPEER=>false,
    ]);
    $res = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($code !== 200) return ['__err' => "HTTP $code: " . substr($res, 0, 200)];
    return json_decode($res, true) ?? ['__err' => 'Не JSON'];
}

$BASE = 'https://api-seller.ozon.ru';

// 1. Список товаров
echo "<h3>Шаг 1: Получаем список товаров...</h3>";
$listR = ozReq("$BASE/v3/product/list", $CLIENT_ID, $API_KEY, [
    'filter'=>['visibility'=>'ALL'],'last_id'=>'','limit'=>100
]);
if (isset($listR['__err'])) { echo "<p class='err'>❌ {$listR['__err']}</p>"; die(); }

$prodIds = array_column($listR['result']['items'] ?? [], 'product_id');
echo "<p class='ok'>✅ Найдено товаров: <strong>" . count($prodIds) . "</strong></p>";

// 2. Детали
echo "<h3>Шаг 2: Получаем детали...</h3>";
$detR = ozReq("$BASE/v3/product/info/list", $CLIENT_ID, $API_KEY, ['product_id'=>$prodIds]);
if (isset($detR['__err'])) { echo "<p class='err'>❌ {$detR['__err']}</p>"; die(); }
$items = $detR['items'] ?? [];
echo "<p class='ok'>✅ Деталей получено: <strong>" . count($items) . "</strong></p>";

// 3. Цены
echo "<h3>Шаг 3: Получаем цены...</h3>";
$priceR = ozReq("$BASE/v5/product/info/prices", $CLIENT_ID, $API_KEY, [
    'filter'=>['product_id'=>$prodIds,'visibility'=>'ALL'],'limit'=>100
]);
$priceMap = [];
foreach ($priceR['items'] ?? [] as $pr) {
    $p = $pr['price'] ?? [];
    $priceMap[$pr['product_id']] = [
        'price'     => (float)($p['price'] ?? 0),
        'old_price' => ($p['old_price'] ?? '0') !== '0' ? (float)$p['old_price'] : null,
    ];
}
echo "<p class='ok'>✅ Цен получено: <strong>" . count($priceMap) . "</strong></p>";

// 4. Остатки
echo "<h3>Шаг 4: Получаем остатки...</h3>";
$stockR = ozReq("$BASE/v4/product/info/stocks", $CLIENT_ID, $API_KEY, [
    'filter'=>['product_id'=>$prodIds,'visibility'=>'ALL'],'last_id'=>'','limit'=>100
]);
$stockMap = [];
foreach ($stockR['items'] ?? [] as $st) {
    $t = 0; foreach ($st['stocks'] ?? [] as $s) $t += (int)($s['present'] ?? 0);
    $stockMap[$st['product_id']] = $t;
}
echo "<p class='ok'>✅ Остатков получено: <strong>" . count($stockMap) . "</strong></p>";

// 5. Определяем категорию
function ozCat(string $name): string {
    $n = mb_strtolower($name);
    foreach (['автомат','ак-','ак47','ак74','калашник','карабин','винтовк'] as $k)
        if (str_contains($n, $k)) return 'rifles';
    return 'pistols';
}

// 6. Импортируем в БД
echo "<h3>Шаг 5: Импорт в базу данных...</h3>";

$imported = 0;
$updated  = 0;
$skipped  = 0;
$results  = [];

foreach ($items as $item) {
    $pid      = $item['id'];
    $name     = trim($item['name'] ?? '');
    $article  = $item['offer_id'] ?? '';
    $price    = $priceMap[$pid]['price']     ?? (float)($item['price'] ?? 0);
    $oldPrice = $priceMap[$pid]['old_price'] ?? null;
    if ($oldPrice == 0) $oldPrice = null;
    $stock    = $stockMap[$pid] ?? 0;
    $img      = $item['images'][0] ?? null;
    $cat      = ozCat($name);

    if (empty($name) || $price <= 0) { $skipped++; continue; }

    // Проверяем по имени (убираем дубли)
    $stmt = $pdo->prepare("SELECT id, price FROM products WHERE name = :name LIMIT 1");
    $stmt->execute([':name' => $name]);
    $ex = $stmt->fetch();

    $status = '';
    if ($ex) {
        $pdo->prepare(
            "UPDATE products SET price=:price, old_price=:op, stock=:stock,
             image=COALESCE(NULLIF(:img,''), image), updated_at=NOW() WHERE id=:id"
        )->execute([':price'=>$price,':op'=>$oldPrice,':stock'=>$stock,':img'=>$img,':id'=>$ex['id']]);
        $status = 'updated';
        $updated++;
    } else {
        $pdo->prepare(
            "INSERT INTO products (name, category, price, old_price, image, description, rating, reviews, stock)
             VALUES (:name, :cat, :price, :op, :img, :desc, 4.5, 0, :stock)"
        )->execute([
            ':name'  => $name,
            ':cat'   => $cat,
            ':price' => $price,
            ':op'    => $oldPrice,
            ':img'   => $img,
            ':desc'  => 'Артикул Ozon: ' . $article . '. Импортировано с Ozon.',
            ':stock' => $stock ?: 0,
        ]);
        $status = 'imported';
        $imported++;
    }

    $results[] = compact('pid','name','article','price','oldPrice','stock','img','cat','status');
}

// 7. Итог
echo "<div class='summary'>";
echo "<p class='ok'>✅ Импортировано новых: <strong>$imported</strong></p>";
echo "<p class='warn'>🔄 Обновлено существующих: <strong>$updated</strong></p>";
if ($skipped) echo "<p class='err'>⏭ Пропущено (нет цены/имени): <strong>$skipped</strong></p>";
echo "</div>";

// 8. Показываем карточки
echo "<h3>Импортированные товары:</h3>";
foreach ($results as $r) {
    $badge = $r['status'] === 'imported'
        ? "<span class='badge badge-ok'>✅ Новый</span>"
        : "<span class='badge badge-warn'>🔄 Обновлён</span>";
    $stockColor = $r['stock'] > 0 ? '#10b981' : '#ef4444';
    $imgTag = $r['img']
        ? "<img src='{$r['img']}' alt='' onerror=\"this.style.display='none'\">"
        : "<div style='width:60px;height:60px;background:#1a1f2e;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:28px'>🔫</div>";
    echo "
    <div class='card'>
      $imgTag
      <div class='info'>
        <div class='name'>{$r['name']}</div>
        <div class='meta'>Артикул: {$r['article']} | Категория: {$r['cat']} | Остаток: <span style='color:$stockColor'>{$r['stock']} шт.</span></div>
      </div>
      <div style='text-align:right'>
        <div class='price'>" . number_format($r['price'], 0, '', ' ') . " ₽</div>
        " . ($r['oldPrice'] ? "<div style='color:#7a8499;text-decoration:line-through;font-size:12px'>" . number_format($r['oldPrice'],0,'',' ') . " ₽</div>" : '') . "
        <div style='margin-top:6px'>$badge</div>
      </div>
    </div>";
}

echo "<br><p class='warn'>⚠️ Удали ozon_import_all.php после использования!</p>";
echo "<p><a href='http://localhost/vr-arms/index.html' style='color:#e63946'>→ Открыть сайт</a></p>";
?>
