<?php
/**
 * ozon_import_shop2.php — импорт товаров из второго магазина Ozon
 * Открой: http://localhost/vr-arms/api/ozon_import_shop2.php
 * Можно использовать для любого магазина: ?shop_id=2
 * УДАЛИ после использования!
 */

header('Content-Type: text/html; charset=utf-8');
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<style>
  body{font-family:'Segoe UI',sans-serif;background:#0a0b0f;color:#e8ecf5;padding:32px;max-width:900px;margin:0 auto}
  h1{color:#e63946} h2{color:#f59e0b;margin-top:28px}
  .ok{color:#10b981} .err{color:#ef4444} .warn{color:#f59e0b}
  .card{background:#12151c;border:1px solid rgba(255,255,255,.07);border-radius:12px;padding:16px;margin:8px 0;display:flex;align-items:center;gap:16px}
  .card img{width:64px;height:64px;object-fit:cover;border-radius:8px;flex-shrink:0;background:#1a1f2e}
  .name{font-weight:700;font-size:14px;margin-bottom:4px}
  .meta{color:#7a8499;font-size:12px}
  .price{font-weight:800;color:#e63946;font-size:16px}
  .badge{display:inline-block;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:600;margin-top:4px}
  .new{background:#10b98122;color:#10b981}
  .upd{background:#f59e0b22;color:#f59e0b}
  .skip{background:#ef444422;color:#ef4444}
  .summary{background:#1a1f2e;border-radius:12px;padding:20px;margin:20px 0}
  .shop-badge{background:#3b82f622;color:#3b82f6;padding:4px 12px;border-radius:20px;font-size:13px;font-weight:600}
</style>";

// Какой магазин импортировать (по умолчанию 2)
$SHOP_ID = isset($_GET['shop_id']) ? (int)$_GET['shop_id'] : 2;

echo "<h1>🟠 Импорт товаров из магазина #$SHOP_ID</h1>";

require_once __DIR__ . '/db.php';

// Читаем магазины из ozon.php
$ozonFile = __DIR__ . '/ozon.php';
if (!file_exists($ozonFile)) {
    echo "<p class='err'>❌ Не найден файл ozon.php</p>"; die();
}

// Подключаем ozon.php только для получения $OZON_SHOPS
// Временно буферизуем вывод чтобы не сломать HTML
ob_start();
// Убираем заголовки из ozon.php временно
$ozonSrc = file_get_contents($ozonFile);
// Извлекаем только массив магазинов через eval
preg_match('/\$OZON_SHOPS\s*=\s*(\[.*?\]);/s', $ozonSrc, $matches);
ob_end_clean();

if (empty($matches[1])) {
    echo "<p class='err'>❌ Не найден массив \$OZON_SHOPS в ozon.php</p>"; die();
}

eval('$OZON_SHOPS = ' . $matches[1] . ';');

// Найти нужный магазин
$shop = null;
foreach ($OZON_SHOPS as $s) {
    if ($s['id'] === $SHOP_ID) { $shop = $s; break; }
}

if (!$shop) {
    echo "<p class='err'>❌ Магазин #$SHOP_ID не найден в ozon.php</p>";
    echo "<p>Доступные магазины:</p><ul>";
    foreach ($OZON_SHOPS as $s) echo "<li>#{$s['id']} — {$s['name']}</li>";
    echo "</ul>"; die();
}

if (empty($shop['client_id']) || empty($shop['api_key'])) {
    echo "<p class='err'>❌ Не заполнены ключи для магазина #{$SHOP_ID} «{$shop['name']}»</p>";
    echo "<p>Открой ozon.php и заполни client_id и api_key для этого магазина.</p>"; die();
}

$CID  = $shop['client_id'];
$KEY  = $shop['api_key'];
$BASE = 'https://api-seller.ozon.ru';

echo "<p>Магазин: <span class='shop-badge'>#{$shop['id']} — {$shop['name']}</span></p>";
echo "<p>Client-Id: <strong>$CID</strong> | Api-Key: <strong>" . substr($KEY,0,8) . "****</strong></p>";

// ── Запрос к Ozon ─────────────────────────────────────────
function ozReq(string $url, string $cid, string $key, array $body): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($body),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            "Client-Id: $cid",
            "Api-Key: $key",
        ],
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($err)        return ['__err' => 'cURL: ' . $err];
    if ($code === 401) return ['__err' => 'HTTP 401 — неверный Api-Key'];
    if ($code === 403) return ['__err' => 'HTTP 403 — нет прав'];
    if ($code !== 200) return ['__err' => "HTTP $code: " . substr($res,0,300)];
    return json_decode($res, true) ?? ['__err' => 'Не JSON'];
}

function ozCat(string $name): string {
    $n = mb_strtolower($name);
    foreach (['автомат','ак-','ак47','ак74','калашник','карабин','винтовк'] as $k)
        if (str_contains($n, $k)) return 'rifles';
    return 'pistols';
}

// ── Шаг 1: Список товаров ─────────────────────────────────
echo "<h2>Шаг 1: Получаем список товаров...</h2>";
$listR = ozReq("$BASE/v3/product/list", $CID, $KEY, [
    'filter'=>['visibility'=>'ALL'], 'last_id'=>'', 'limit'=>100,
]);
if (isset($listR['__err'])) { echo "<p class='err'>❌ {$listR['__err']}</p>"; die(); }

$prodIds = array_column($listR['result']['items'] ?? [], 'product_id');
echo "<p class='ok'>✅ Найдено: <strong>" . count($prodIds) . " товаров</strong></p>";

if (empty($prodIds)) {
    echo "<p class='warn'>В магазине нет товаров.</p>"; die();
}

// ── Шаг 2: Детали ─────────────────────────────────────────
echo "<h2>Шаг 2: Получаем детали...</h2>";
$detR = ozReq("$BASE/v3/product/info/list", $CID, $KEY, ['product_id'=>$prodIds]);
if (isset($detR['__err'])) { echo "<p class='err'>❌ {$detR['__err']}</p>"; die(); }
$items = $detR['items'] ?? [];
echo "<p class='ok'>✅ Деталей: <strong>" . count($items) . "</strong></p>";

// ── Шаг 3: Цены ───────────────────────────────────────────
echo "<h2>Шаг 3: Получаем цены...</h2>";
$priceR = ozReq("$BASE/v5/product/info/prices", $CID, $KEY, [
    'filter'=>['product_id'=>$prodIds,'visibility'=>'ALL'], 'limit'=>100,
]);
$pm = [];
foreach ($priceR['items'] ?? [] as $pr) {
    $p = $pr['price'] ?? [];
    $pm[$pr['product_id']] = [
        'price'     => (float)($p['price'] ?? 0),
        'old_price' => ($p['old_price']??'0') !== '0' ? (float)$p['old_price'] : null,
    ];
}
echo "<p class='ok'>✅ Цен: <strong>" . count($pm) . "</strong></p>";

// ── Шаг 4: Остатки ────────────────────────────────────────
echo "<h2>Шаг 4: Получаем остатки...</h2>";
$stockR = ozReq("$BASE/v4/product/info/stocks", $CID, $KEY, [
    'filter'=>['product_id'=>$prodIds,'visibility'=>'ALL'], 'last_id'=>'', 'limit'=>100,
]);
$sm = [];
foreach ($stockR['items'] ?? [] as $st) {
    $t = 0;
    foreach ($st['stocks'] ?? [] as $s) $t += (int)($s['present'] ?? 0);
    $sm[$st['product_id']] = $t;
}
echo "<p class='ok'>✅ Остатков: <strong>" . count($sm) . "</strong></p>";

// ── Шаг 5: Импорт в БД ────────────────────────────────────
echo "<h2>Шаг 5: Импорт в базу данных...</h2>";

$imported = 0;
$updated  = 0;
$skipped  = 0;
$results  = [];

foreach ($items as $item) {
    $pid      = $item['id'];
    $name     = trim($item['name'] ?? '');
    $article  = $item['offer_id'] ?? '';
    $price    = $pm[$pid]['price']     ?? (float)($item['price'] ?? 0);
    $oldPrice = $pm[$pid]['old_price'] ?? null;
    $stock    = $sm[$pid] ?? 0;
    $img      = $item['images'][0]  ?? null;
    $cat      = ozCat($name);

    if (empty($name) || $price <= 0) {
        $skipped++;
        $results[] = ['name'=>$name,'status'=>'skip','price'=>$price,'stock'=>$stock,'img'=>$img,'oldPrice'=>$oldPrice];
        continue;
    }

    $stmt = $pdo->prepare("SELECT id FROM products WHERE name=:name LIMIT 1");
    $stmt->execute([':name' => $name]);
    $ex = $stmt->fetch();

    if ($ex) {
        $pdo->prepare(
            "UPDATE products SET price=:price, old_price=:op, stock=:stock,
             image=COALESCE(NULLIF(:img,''), image) WHERE id=:id"
        )->execute([':price'=>$price,':op'=>$oldPrice,':stock'=>$stock,':img'=>$img,':id'=>$ex['id']]);
        $updated++;
        $results[] = ['name'=>$name,'status'=>'updated','price'=>$price,'stock'=>$stock,'img'=>$img,'oldPrice'=>$oldPrice];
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
            ':desc'  => "Артикул Ozon: $article | {$shop['name']}",
            ':stock' => $stock ?: 0,
        ]);
        $imported++;
        $results[] = ['name'=>$name,'status'=>'imported','price'=>$price,'stock'=>$stock,'img'=>$img,'oldPrice'=>$oldPrice];
    }
}

// ── Итог ──────────────────────────────────────────────────
echo "<div class='summary'>";
echo "<p class='ok' style='font-size:16px'>✅ Импортировано новых: <strong>$imported</strong></p>";
echo "<p class='warn' style='font-size:16px'>🔄 Обновлено: <strong>$updated</strong></p>";
if ($skipped) echo "<p class='err'>⏭ Пропущено: <strong>$skipped</strong></p>";
echo "</div>";

// ── Карточки ──────────────────────────────────────────────
echo "<h2>Результат:</h2>";
foreach ($results as $r) {
    $badge = match($r['status']) {
        'imported' => "<span class='badge new'>✅ Новый</span>",
        'updated'  => "<span class='badge upd'>🔄 Обновлён</span>",
        default    => "<span class='badge skip'>⏭ Пропущен</span>",
    };
    $stockC = $r['stock'] > 0 ? '#10b981' : '#ef4444';
    $imgTag = $r['img']
        ? "<img src='{$r['img']}' onerror=\"this.src='';this.style.display='none'\">"
        : "<div style='width:64px;height:64px;background:#1a1f2e;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:28px'>🔫</div>";

    echo "
    <div class='card'>
      $imgTag
      <div style='flex:1'>
        <div class='name'>{$r['name']}</div>
        <div class='meta'>Остаток: <span style='color:$stockC'>{$r['stock']} шт.</span></div>
        $badge
      </div>
      <div style='text-align:right'>
        <div class='price'>" . number_format($r['price'],0,'',' ') . " ₽</div>
        " . ($r['oldPrice'] ? "<div style='color:#7a8499;text-decoration:line-through;font-size:12px'>" . number_format($r['oldPrice'],0,'',' ') . " ₽</div>" : '') . "
      </div>
    </div>";
}

echo "<br><p class='warn'>⚠️ Удали этот файл после использования!</p>";
echo "<p><a href='http://localhost/vr-arms/index.html' style='color:#e63946'>→ Открыть сайт</a> | ";
echo "<a href='?shop_id=1' style='color:#3b82f6'>Магазин 1</a> | ";
echo "<a href='?shop_id=2' style='color:#3b82f6'>Магазин 2</a></p>";
?>
