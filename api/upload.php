<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST')    { http_response_code(405); echo json_encode(['error' => 'Method not allowed']); exit; }


$uploadDir = __DIR__ . '/../uploads/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}


if (!empty($_FILES['image'])) {
    $file     = $_FILES['image'];
    $maxSize  = 5 * 1024 * 1024; // 5 МБ

    if ($file['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['error' => 'Ошибка загрузки файла: ' . $file['error']]); exit;
    }
    if ($file['size'] > $maxSize) {
        echo json_encode(['error' => 'Файл слишком большой. Максимум 5 МБ']); exit;
    }

    $allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    $mime    = mime_content_type($file['tmp_name']);
    if (!in_array($mime, $allowed)) {
        echo json_encode(['error' => 'Разрешены только JPG, PNG, WEBP, GIF']); exit;
    }

    $ext      = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = uniqid('prod_', true) . '.' . strtolower($ext);
    $destPath = $uploadDir . $filename;
    $webPath  = '/vr-arms/uploads/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        echo json_encode(['error' => 'Не удалось сохранить файл']); exit;
    }

    echo json_encode(['success' => true, 'url' => $webPath]);
    exit;
}

// ── Вариант 2: загрузка base64 из JS ─────────────────────
$body = json_decode(file_get_contents('php://input'), true);
$b64  = $body['base64'] ?? '';

if (!$b64) {
    echo json_encode(['error' => 'Нет данных']); exit;
}

// Разбираем data:image/jpeg;base64,....
if (!preg_match('/^data:image\/(\w+);base64,(.+)$/', $b64, $m)) {
    echo json_encode(['error' => 'Неверный формат base64']); exit;
}

$ext      = strtolower($m[1]);
$data     = base64_decode($m[2]);
if (!$data) {
    echo json_encode(['error' => 'Ошибка декодирования base64']); exit;
}

if (strlen($data) > 5 * 1024 * 1024) {
    echo json_encode(['error' => 'Файл слишком большой. Максимум 5 МБ']); exit;
}

$filename = uniqid('prod_', true) . '.' . $ext;
$destPath = $uploadDir . $filename;
$webPath  = '/vr-arms/uploads/' . $filename;

if (file_put_contents($destPath, $data) === false) {
    echo json_encode(['error' => 'Не удалось сохранить файл на диск']); exit;
}

echo json_encode(['success' => true, 'url' => $webPath]);
