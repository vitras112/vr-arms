<?php
/**
 * fix_passwords.php
 * Запусти ОДИН РАЗ: http://localhost/vr-arms/fix_passwords.php
 * После запуска УДАЛИ этот файл!
 *
 * Что делает:
 * 1. Создаёт правильные bcrypt-хэши для тестовых пользователей
 * 2. Обновляет их в базе данных
 * 3. Показывает результат
 */

require_once __DIR__ . '/api/db.php';

$users = [
    ['email' => 'admin@vrarms.ru', 'password' => 'admin123', 'role' => 'admin'],
    ['email' => 'ivan@mail.ru',    'password' => 'user123',  'role' => 'user'],
    ['email' => 'alex@mail.ru',    'password' => 'user123',  'role' => 'user'],
    ['email' => 'masha@gmail.com', 'password' => 'user123',  'role' => 'user'],
    ['email' => 'dmitry@yandex.ru','password' => 'user123',  'role' => 'user'],
    ['email' => 'olga@mail.ru',    'password' => 'user123',  'role' => 'user'],
];

echo "<h2>Исправление паролей VR-Arms</h2><pre>";

$updated = 0;
$inserted = 0;

foreach ($users as $u) {
    $hash = password_hash($u['password'], PASSWORD_BCRYPT);

    // Проверить, существует ли пользователь
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = :email");
    $stmt->execute([':email' => $u['email']]);
    $existing = $stmt->fetch();

    if ($existing) {
        // Обновить хэш
        $pdo->prepare("UPDATE users SET password_hash = :hash WHERE email = :email")
            ->execute([':hash' => $hash, ':email' => $u['email']]);
        echo "✅ Обновлён: {$u['email']} / {$u['password']}\n";
        $updated++;
    } else {
        // Вставить нового пользователя
        $name = match($u['email']) {
            'admin@vrarms.ru'  => 'Администратор',
            'ivan@mail.ru'     => 'Иван Иванов',
            'alex@mail.ru'     => 'Александр К.',
            'masha@gmail.com'  => 'Мария П.',
            'dmitry@yandex.ru' => 'Дмитрий С.',
            'olga@mail.ru'     => 'Ольга Н.',
            default            => $u['email'],
        };
        $status = $u['role'] === 'admin' ? 'active' : 'active';
        $pdo->prepare(
            "INSERT INTO users (name, email, password_hash, role, status) VALUES (:name, :email, :hash, :role, :status)"
        )->execute([
            ':name'   => $name,
            ':email'  => $u['email'],
            ':hash'   => $hash,
            ':role'   => $u['role'],
            ':status' => $status,
        ]);
        echo "➕ Добавлен: {$u['email']} / {$u['password']}\n";
        $inserted++;
    }

    // Проверка — убедимся что хэш работает
    $ok = password_verify($u['password'], $hash) ? '✅ verify OK' : '❌ verify FAILED';
    echo "   Хэш: {$hash}\n   {$ok}\n\n";
}

echo "\n";
echo "Обновлено: {$updated}, Добавлено: {$inserted}\n\n";
echo "═══════════════════════════════════════\n";
echo "Тестовые аккаунты:\n";
echo "  Администратор: admin@vrarms.ru / admin123\n";
echo "  Пользователь:  ivan@mail.ru    / user123\n";
echo "═══════════════════════════════════════\n";
echo "\n⚠️  УДАЛИ ЭТОТ ФАЙЛ ПОСЛЕ ИСПОЛЬЗОВАНИЯ!\n";
echo "</pre>";

// Показать всех пользователей в БД
echo "<h3>Пользователи в БД:</h3><table border='1' cellpadding='6'>";
echo "<tr><th>ID</th><th>Имя</th><th>Email</th><th>Роль</th><th>Статус</th></tr>";
$rows = $pdo->query("SELECT id, name, email, role, status FROM users ORDER BY id")->fetchAll();
foreach ($rows as $r) {
    echo "<tr><td>{$r['id']}</td><td>{$r['name']}</td><td>{$r['email']}</td><td>{$r['role']}</td><td>{$r['status']}</td></tr>";
}
echo "</table>";
?>
