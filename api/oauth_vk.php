<?php
/**
 * api/oauth_vk.php — OAuth авторизация через VK
 *
 * НАСТРОЙКА:
 * 1. vk.com/editapp?act=create → Создать приложение → Веб-сайт
 * 2. Настройки → Authorized redirect URI: http://localhost/vr-arms/api/oauth_vk.php
 * 3. Вставь APP_ID и APP_SECRET ниже
 */

session_start();
require_once __DIR__ . '/db.php';

// ══════════════════════════════════════════
$VK_APP_ID      = '';   // ← вставь App ID (числовой)
$VK_APP_SECRET  = '';   // ← вставь Secure Key
$VK_REDIRECT_URI = 'http://localhost/vr-arms/api/oauth_vk.php';
$SITE_URL        = 'http://localhost/vr-arms/index.html';
// ══════════════════════════════════════════

// Шаг 1: Редирект на VK
if (!isset($_GET['code'])) {
    $state = bin2hex(random_bytes(16));
    $_SESSION['oauth_state_vk'] = $state;

    $params = http_build_query([
        'client_id'     => $VK_APP_ID,
        'redirect_uri'  => $VK_REDIRECT_URI,
        'response_type' => 'code',
        'scope'         => 'email',
        'state'         => $state,
        'v'             => '5.199',
        'display'       => 'popup',
    ]);

    header('Location: https://oauth.vk.com/authorize?' . $params);
    exit;
}

// Шаг 2: Получили code от VK
$code  = $_GET['code']  ?? '';
$state = $_GET['state'] ?? '';

if ($state !== ($_SESSION['oauth_state_vk'] ?? '')) {
    die(oauthError('Неверный state'));
}
unset($_SESSION['oauth_state_vk']);

// Обмен code → access_token
$tokenUrl = 'https://oauth.vk.com/access_token?' . http_build_query([
    'client_id'     => $VK_APP_ID,
    'client_secret' => $VK_APP_SECRET,
    'redirect_uri'  => $VK_REDIRECT_URI,
    'code'          => $code,
]);

$tokenRes = json_decode(file_get_contents($tokenUrl), true) ?? [];

if (empty($tokenRes['access_token'])) {
    die(oauthError('Не удалось получить токен VK: ' . json_encode($tokenRes)));
}

$accessToken = $tokenRes['access_token'];
$vkUserId    = $tokenRes['user_id']   ?? '';
$email       = $tokenRes['email']     ?? ''; // VK возвращает email здесь

// Получаем профиль
$profileUrl = 'https://api.vk.com/method/users.get?' . http_build_query([
    'user_ids'     => $vkUserId,
    'fields'       => 'photo_100',
    'access_token' => $accessToken,
    'v'            => '5.199',
]);

$profileRes = json_decode(file_get_contents($profileUrl), true);
$profile    = $profileRes['response'][0] ?? [];

$firstName = $profile['first_name'] ?? '';
$lastName  = $profile['last_name']  ?? '';
$fullName  = trim("$firstName $lastName") ?: "VK User $vkUserId";

// Если email не получен от VK — генерируем технический
if (empty($email)) {
    $email = "vk_{$vkUserId}@vk.vrarms.local";
}

// Сохраняем в БД
$user = findOrCreateUser($email, $fullName, 'vk', (string)$vkUserId);

redirectWithUser($user, $SITE_URL);


function findOrCreateUser(string $email, string $name, string $provider, string $providerId): array {
    global $pdo;

    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = :email LIMIT 1");
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();

    if ($user) {
        if (empty($user['name'])) {
            $pdo->prepare("UPDATE users SET name = :name WHERE id = :id")
                ->execute([':name' => $name, ':id' => $user['id']]);
            $user['name'] = $name;
        }
    } else {
        $hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);
        $pdo->prepare(
            "INSERT INTO users (name, email, password_hash, role, status)
             VALUES (:name, :email, :hash, 'user', 'active')"
        )->execute([':name' => $name, ':email' => $email, ':hash' => $hash]);

        $user = [
            'id'    => (int)$pdo->lastInsertId(),
            'name'  => $name,
            'email' => $email,
            'role'  => 'user',
        ];
    }

    return $user;
}

function redirectWithUser(array $user, string $siteUrl): void {
    $userData = json_encode([
        'id'    => $user['id'],
        'name'  => $user['name'],
        'email' => $user['email'],
        'role'  => $user['role'] ?? 'user',
    ], JSON_UNESCAPED_UNICODE);

    $token = base64_encode($userData);
    header('Location: ' . $siteUrl . '?oauth_token=' . urlencode($token) . '#oauth');
    exit;
}

function oauthError(string $msg): string {
    return '<script>alert("Ошибка VK OAuth: ' . addslashes($msg) . '");window.location="http://localhost/vr-arms/index.html";</script>';
}
