<?php
/**
 * config.php — Все секретные ключи в одном файле
 *
 * ⚠️ ВАЖНО: Этот файл НЕ должен быть доступен из браузера.
 * Добавь в C:\xampp\htdocs\vr-arms\.htaccess строку:
 *   <Files "config.php">
 *     Order Allow,Deny
 *     Deny from all
 *   </Files>
 *
 * После получения нового токена Ozon — вставь его сюда.
 * Текущий токен b5f2be5b-... СКОМПРОМЕТИРОВАН — отзови его!
 */

// ── БАЗА ДАННЫХ ───────────────────────────────────────────
define('DB_HOST', 'localhost');
define('DB_NAME', 'vrarms_db');
define('DB_USER', 'root');
define('DB_PASS', '');

// ── OZON SELLER API ───────────────────────────────────────
// Получи новый токен: seller.ozon.ru → Настройки → API ключи
define('OZON_CLIENT_ID',  '1114124'); // числовой ID магазина
define('OZON_API_KEY',    'b5f2be5b-5552-4fe3-83ed-6b6313924e1c');   // новый UUID после отзыва старого
define('OZON_SIMULATION', false);                    // false = реальный API

// ── EMAIL (PHPMailer / SMTP) ──────────────────────────────
// Для Gmail: включи "Двухфакторную аутентификацию" и создай "Пароль приложения"
// myaccount.google.com → Безопасность → Пароли приложений
define('MAIL_HOST',       'smtp.gmail.com');   // или smtp.yandex.ru, smtp.mail.ru
define('MAIL_PORT',       587);                // 587 = TLS, 465 = SSL
define('MAIL_USERNAME',   'your@gmail.com');   // твой email
define('MAIL_PASSWORD',   'xxxx xxxx xxxx xxxx'); // пароль приложения (16 символов)
define('MAIL_FROM_NAME',  'VR-Arms');
define('MAIL_ENCRYPTION', 'tls');              // tls или ssl

// ── НАСТРОЙКИ САЙТА ───────────────────────────────────────
define('SITE_URL',        'http://localhost/vr-arms');
define('SITE_NAME',       'VR-Arms');
