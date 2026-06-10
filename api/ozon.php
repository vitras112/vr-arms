<?php
/**
 * api/ozon.php — Ozon Seller API (поддержка нескольких магазинов)
 *
 * Рабочие эндпоинты:
 *   v3/product/list        — список товаров
 *   v3/product/info/list   — детали
 *   v5/product/info/prices — цены
 *   v4/product/info/stocks — остатки
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

require_once __DIR__ . '/db.php';

// ══════════════════════════════════════════════════════════
// МАГАЗИНЫ — добавляй сколько нужно
// Получить ключи: seller.ozon.ru → Настройки → API ключи
// ══════════════════════════════════════════════════════════
$OZON_SHOPS = [
    [
        'id'        => 1,
        'name'      => 'Магазин 1 — ИП Зорина',   // название для отображения
        'client_id' => '2431704',                   // числовой Client-Id
        'api_key'   => '93319fd5-770a-4153-adaf-b530a824260e',                           // ← вставь полный UUID токен
    ],
    [
        'id'        => 2,
        'name'      => 'Магазин 2',                 // название второго магазина
        'client_id' => '1114124',                           // ← Client-Id второго магазина
        'api_key'   => 'b5f2be5b-5552-4fe3-83ed-6b6313924e1c',                           // ← Api-Key второго магазина
    ],
    // Добавляй магазины по аналогии:
    // [
    //     'id'        => 3,
    //     'name'      => 'Магазин 3',
    //     'client_id' => '',
    //     'api_key'   => '',
    // ],
];

$BASE   = 'https://api-seller.ozon.ru';
$action = $_GET['action'] ?? 'list';

// Какой магазин использовать (по умолчанию — все активные)
$shopId = isset($_GET['shop_id']) ? (int)$_GET['shop_id'] : 0;

// Фильтруем магазины — только с заполненными ключами
$activeShops = array_filter($OZON_SHOPS, fn($s) =>
    !empty($s['client_id']) && !empty($s['api_key'])
);

// Если указан конкретный магазин — берём только его
if ($shopId > 0) {
    $activeShops = array_filter($activeShops, fn($s) => $s['id'] === $shopId);
}

// ── Запрос к Ozon ─────────────────────────────────────────
function oz(string $endpoint, string $clientId, string $apiKey, array $body): array {
    global $BASE;
    $ch = curl_init($BASE . $endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($body),
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Client-Id: ' . $clientId,
            'Api-Key: '   . $apiKey,
        ],
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);

    if ($cerr)         return ['__err' => 'cURL: ' . $cerr];
    if ($code === 401) return ['__err' => 'HTTP 401 — неверный токен'];
    if ($code === 403) return ['__err' => 'HTTP 403 — нет прав'];
    if ($code !== 200) return ['__err' => "HTTP $code: " . substr($res, 0, 200)];
    return json_decode($res, true) ?? ['__err' => 'Не JSON'];
}
function ozErr(array $r): bool { return isset($r['__err']); }

// ── Категория по названию ─────────────────────────────────
function ozCat(string $name): string {
    $n = mb_strtolower($name);
    foreach (['автомат','ак-','ак47','ак74','калашник','карабин','винтовк'] as $k)
        if (str_contains($n, $k)) return 'rifles';
    return 'pistols';
}

// ── Получить товары одного магазина ──────────────────────
function fetchShopProducts(array $shop): array {
    $cid = $shop['client_id'];
    $key = $shop['api_key'];
    global $BASE;

    // Список ID
    $listR = oz('/v3/product/list', $cid, $key, [
        'filter'  => ['visibility' => 'ALL'],
        'last_id' => '',
        'limit'   => 100,
    ]);
    if (ozErr($listR)) return ['error' => $shop['name'] . ': ' . $listR['__err']];

    $prodIds = array_column($listR['result']['items'] ?? [], 'product_id');
    if (empty($prodIds)) return ['products' => [], 'shop' => $shop['name']];

    // Детали
    $detR = oz('/v3/product/info/list', $cid, $key, ['product_id' => $prodIds]);
    if (ozErr($detR)) return ['error' => $shop['name'] . ': ' . $detR['__err']];

    // Цены
    $priceR = oz('/v5/product/info/prices', $cid, $key, [
        'filter' => ['product_id' => $prodIds, 'visibility' => 'ALL'],
        'limit'  => 100,
    ]);
    $pm = [];
    foreach ($priceR['items'] ?? [] as $pr) {
        $p = $pr['price'] ?? [];
        $pm[$pr['product_id']] = [
            'price'     => (float)($p['price'] ?? 0),
            'old_price' => ($p['old_price'] ?? '0') !== '0' ? (float)$p['old_price'] : null,
        ];
    }

    // Остатки
    $stockR = oz('/v4/product/info/stocks', $cid, $key, [
        'filter'  => ['product_id' => $prodIds, 'visibility' => 'ALL'],
        'last_id' => '',
        'limit'   => 100,
    ]);
    $sm = [];
    foreach ($stockR['items'] ?? [] as $st) {
        $t = 0;
        foreach ($st['stocks'] ?? [] as $s) $t += (int)($s['present'] ?? 0);
        $sm[$st['product_id']] = $t;
    }

    // Собираем
    $products = [];
    foreach ($detR['items'] ?? [] as $item) {
        $pid = $item['id'];
        $products[] = [
            'ozon_id'    => (string)$pid,
            'article'    => $item['offer_id'] ?? '',
            'name'       => $item['name']     ?? '',
            'price'      => $pm[$pid]['price']     ?? (float)($item['price'] ?? 0),
            'old_price'  => $pm[$pid]['old_price'] ?? null,
            'ozon_price' => $pm[$pid]['price']     ?? 0,
            'stock'      => $sm[$pid] ?? 0,
            'rating'     => 0,
            'reviews'    => 0,
            'category'   => ozCat($item['name'] ?? ''),
            'images'     => array_values(array_slice($item['images'] ?? [], 0, 3)),
            'barcode'    => $item['barcodes'][0] ?? '',
            'status'     => ($item['is_archived'] ?? false) ? 'archived' : 'active',
            'ozon_url'   => 'https://www.ozon.ru/product/' . $pid,
            'description'=> '',
            'shop_id'    => $shop['id'],      // ← из какого магазина
            'shop_name'  => $shop['name'],    // ← название магазина
        ];
    }

    return ['products' => $products, 'shop' => $shop['name']];
}

// ════════════════════════════════════════════════════════════
// action=list — список магазинов и их товары
// ════════════════════════════════════════════════════════════
if ($action === 'shops') {
    // Вернуть список всех настроенных магазинов
    $result = array_map(fn($s) => [
        'id'     => $s['id'],
        'name'   => $s['name'],
        'active' => !empty($s['client_id']) && !empty($s['api_key']),
    ], $OZON_SHOPS);
    echo json_encode(['shops' => array_values($result)], JSON_UNESCAPED_UNICODE);
    exit;
}

// ════════════════════════════════════════════════════════════
// action=list — товары всех (или одного) магазинов
// ════════════════════════════════════════════════════════════
if ($action === 'list') {

    if (empty($activeShops)) {
        echo json_encode([
            'simulation' => false,
            'products'   => [],
            'message'    => 'Нет активных магазинов. Заполни client_id и api_key в ozon.php',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $allProducts = [];
    $errors      = [];

    foreach ($activeShops as $shop) {
        $result = fetchShopProducts($shop);
        if (isset($result['error'])) {
            $errors[] = $result['error'];
        } else {
            $allProducts = array_merge($allProducts, $result['products'] ?? []);
        }
    }

    echo json_encode([
        'simulation' => false,
        'total'      => count($allProducts),
        'shops'      => count($activeShops),
        'products'   => $allProducts,
        'errors'     => $errors,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ════════════════════════════════════════════════════════════
// action=import — импорт товаров в БД
// ════════════════════════════════════════════════════════════
if ($action === 'import' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $data    = json_decode(file_get_contents('php://input'), true);
    $ozonIds = array_map('intval', $data['ozon_ids'] ?? []);
    $sid     = (int)($data['shop_id'] ?? 1);

    $shop = array_values(array_filter($OZON_SHOPS, fn($s) => $s['id'] === $sid))[0]
         ?? array_values($activeShops)[0]
         ?? null;

    if (!$shop) { echo json_encode(['error' => 'Магазин не найден']); exit; }

    $cid = $shop['client_id'];
    $key = $shop['api_key'];

    $detR   = oz('/v3/product/info/list', $cid, $key, ['product_id' => $ozonIds]);
    if (ozErr($detR)) { echo json_encode(['error' => $detR['__err']], JSON_UNESCAPED_UNICODE); exit; }

    $priceR = oz('/v5/product/info/prices', $cid, $key, [
        'filter' => ['product_id'=>$ozonIds,'visibility'=>'ALL'],'limit'=>100,
    ]);
    $pm = [];
    foreach ($priceR['items'] ?? [] as $pr) {
        $p = $pr['price'] ?? [];
        $pm[$pr['product_id']] = [
            'price'     => (float)($p['price'] ?? 0),
            'old_price' => ($p['old_price']??'0')!=='0' ? (float)$p['old_price'] : null,
        ];
    }

    $stockR = oz('/v4/product/info/stocks', $cid, $key, [
        'filter'=>['product_id'=>$ozonIds,'visibility'=>'ALL'],'last_id'=>'','limit'=>100,
    ]);
    $sm = [];
    foreach ($stockR['items'] ?? [] as $st) {
        $t = 0; foreach ($st['stocks']??[] as $s) $t += (int)($s['present']??0);
        $sm[$st['product_id']] = $t;
    }

    $imported = 0; $updated = 0;
    foreach ($detR['items'] ?? [] as $item) {
        $pid      = $item['id'];
        $name     = $item['name']     ?? '';
        $article  = $item['offer_id'] ?? '';
        $price    = $pm[$pid]['price']     ?? (float)($item['price'] ?? 0);
        $oldPrice = $pm[$pid]['old_price'] ?? null;
        $stock    = $sm[$pid] ?? 0;
        $img      = $item['images'][0] ?? null;
        $cat      = ozCat($name);

        $stmt = $pdo->prepare("SELECT id FROM products WHERE name=:name LIMIT 1");
        $stmt->execute([':name'=>$name]);
        $ex = $stmt->fetch();

        if ($ex) {
            $pdo->prepare("UPDATE products SET price=:price,old_price=:op,stock=:stock,image=COALESCE(NULLIF(:img,''),image) WHERE id=:id")
                ->execute([':price'=>$price,':op'=>$oldPrice,':stock'=>$stock,':img'=>$img,':id'=>$ex['id']]);
            $updated++;
        } else {
            $pdo->prepare(
                "INSERT INTO products (name,category,price,old_price,image,description,rating,reviews,stock)
                 VALUES(:name,:cat,:price,:op,:img,:desc,4.5,0,:stock)"
            )->execute([
                ':name'=>$name,':cat'=>$cat,':price'=>$price,':op'=>$oldPrice,
                ':img'=>$img,':desc'=>"Ozon: $article | {$shop['name']}",':stock'=>$stock?:0,
            ]);
            $imported++;
        }
    }

    echo json_encode([
        'success'  => true,
        'imported' => $imported,
        'updated'  => $updated,
        'message'  => "Импортировано: $imported, обновлено: $updated",
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// ════════════════════════════════════════════════════════════
// action=sync_prices — синхронизация цен всех магазинов
// ════════════════════════════════════════════════════════════
if ($action === 'sync_prices' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $totalSynced = 0;

    foreach ($activeShops as $shop) {
        $result = fetchShopProducts($shop);
        foreach ($result['products'] ?? [] as $p) {
            $stmt = $pdo->prepare("SELECT id FROM products WHERE name=:name LIMIT 1");
            $stmt->execute([':name'=>$p['name']]);
            $ex = $stmt->fetch();
            if ($ex && $p['price'] > 0) {
                $pdo->prepare("UPDATE products SET price=:price,stock=:stock WHERE id=:id")
                    ->execute([':price'=>$p['price'],':stock'=>$p['stock'],':id'=>$ex['id']]);
                $totalSynced++;
            }
        }
    }

    echo json_encode([
        'success' => true,
        'synced'  => $totalSynced,
        'message' => "Обновлено $totalSynced товаров из " . count($activeShops) . " магазинов",
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

echo json_encode(['error' => 'Неизвестное действие'], JSON_UNESCAPED_UNICODE);