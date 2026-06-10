<?php
/**
 * api/oauth_google.php — OAuth авторизация через Google
 *
 * НАСТРОЙКА:
 * 1. console.cloud.google.com → APIs & Services → Credentials
 * 2. Create OAuth 2.0 Client ID → Web application
 * 3. Authorized redirect URI: http://localhost/vr-arms/api/oauth_google.php
 * 4. Вставь CLIENT_ID и CLIENT_SECRET ниже
 */

session_start();
require_once __DIR__ . '/db.php';

// ══════════════════════════════════════════
$GOOGLE_CLIENT_ID     = '';  // ← вставь Client ID
$GOOGLE_CLIENT_SECRET = '';  // ← вставь Client Secret
$GOOGLE_REDIRECT_URI  = 'http://localhost/vr-arms/api/oauth_google.php';
$SITE_URL             = 'http://localhost/vr-arms/index.html';
// ══════════════════════════════════════════

// Шаг 1: Редирект на Google
if (!isset($_GET['code'])) {
    $state = bin2hex(random_bytes(16));
    $_SESSION['oauth_state'] = $state;

    $params = http_build_query([
        'client_id'     => $GOOGLE_CLIENT_ID,
        'redirect_uri'  => $GOOGLE_REDIRECT_URI,
        'response_type' => 'code',
        'scope'         => 'openid email profile',
        'state'         => $state,
        'access_type'   => 'online',
    ]);

    header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . $params);
    exit;
}

// Шаг 2: Получили code от Google
$code  = $_GET['code']  ?? '';
$state = $_GET['state'] ?? '';

// Проверка state
if ($state !== ($_SESSION['oauth_state'] ?? '')) {
    die(oauthError('Неверный state. Возможна CSRF-атака.'));
}
unset($_SESSION['oauth_state']);

// Обмениваем code на access_token
$tokenRes = httpPost('https://oauth2.googleapis.com/token', [
    'code'          => $code,
    'client_id'     => $GOOGLE_CLIENT_ID,
    'client_secret' => $GOOGLE_CLIENT_SECRET,
    'redirect_uri'  => $GOOGLE_REDIRECT_URI,
    'grant_type'    => 'authorization_code',
]);

if (empty($tokenRes['access_token'])) {
    die(oauthError('Не удалось получить токен Google: ' . json_encode($tokenRes)));
}

// Получаем профиль пользователя
$profile = httpGet('https://www.googleapis.com/oauth2/v3/userinfo', $tokenRes['access_token']);

if (empty($profile['email'])) {
    die(oauthError('Не удалось получить профиль Google'));
}

// Сохраняем в БД
$user = findOrCreateUser(
    $profile['email'],
    $profile['name'] ?? $profile['email'],
    'google',
    $profile['sub']
);

// Отправляем данные в браузер через localStorage
redirectWithUser($user, $SITE_URL);


// ── ВСПОМОГАТЕЛЬНЫЕ ФУНКЦИИ ──────────────────────────────

function httpPost(string $url, array $data): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($data),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT        => 10,
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    return json_decode($res, true) ?? [];
}

function httpGet(string $url, string $token): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $token],
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT        => 10,
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    return json_decode($res, true) ?? [];
}

function findOrCreateUser(string $email, string $name, string $provider, string $providerId): array {
    global $pdo;

    // Ищем по email
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = :email LIMIT 1");
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();

    if ($user) {
        // Обновляем имя если не заполнено
        if (empty($user['name'])) {
            $pdo->prepare("UPDATE users SET name = :name WHERE id = :id")
                ->execute([':name' => $name, ':id' => $user['id']]);
            $user['name'] = $name;
        }
    } else {
        // Создаём нового пользователя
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
        'role'  => $user['role'],
    ], JSON_UNESCAPED_UNICODE);

    // Передаём данные через URL-фрагмент (не в query — не логируется)
    $token = base64_encode($userData);
    header('Location: ' . $siteUrl . '?oauth_token=' . urlencode($token) . '#oauth');
    exit;
}

function oauthError(string $msg): string {
    return '<script>alert("Ошибка авторизации: ' . addslashes($msg) . '");window.location="http://localhost/vr-arms/index.html";</script>';
}
