<?php
// api/db.php — только подключение к MySQL, без заголовков
$DB_HOST = 'localhost';
$DB_NAME = 'vrarms_db';
$DB_USER = 'root';
$DB_PASS = ''; // стандартный пустой пароль XAMPP

try {
    $pdo = new PDO(
        "mysql:host={$DB_HOST};dbname={$DB_NAME};charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'DB error: ' . $e->getMessage()]);
    exit;
}