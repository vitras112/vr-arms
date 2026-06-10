-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Хост: 127.0.0.1
-- Время создания: Июн 06 2026 г., 07:28
-- Версия сервера: 10.4.32-MariaDB
-- Версия PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- База данных: `vrarms_db`
--

-- --------------------------------------------------------

--
-- Структура таблицы `chat_messages`
--

CREATE TABLE `chat_messages` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `from_admin` tinyint(1) DEFAULT 0,
  `message` text NOT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп данных таблицы `chat_messages`
--

INSERT INTO `chat_messages` (`id`, `user_id`, `from_admin`, `message`, `is_read`, `created_at`) VALUES
(1, 2, 0, 'Здравствуйте! Когда будет доставка моего заказа ORD-002?', 1, '2026-05-22 19:04:46'),
(2, 2, 1, 'Добрый день! Ваш заказ уже в пути, ожидайте 1-2 дня.', 1, '2026-05-22 19:04:46'),
(3, 2, 0, 'Спасибо большое!', 1, '2026-05-22 19:04:46'),
(4, 3, 0, 'Есть ли скидки на оптовые заказы?', 1, '2026-05-22 19:04:46');

-- --------------------------------------------------------

--
-- Структура таблицы `orders`
--

CREATE TABLE `orders` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `status` enum('new','processing','shipping','delivered','cancelled') DEFAULT 'new',
  `total` decimal(10,2) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп данных таблицы `orders`
--

INSERT INTO `orders` (`id`, `user_id`, `status`, `total`, `created_at`, `updated_at`) VALUES
(1, 2, 'delivered', 2190.00, '2026-05-01 07:23:00', '2026-05-22 17:46:45'),
(2, 2, 'shipping', 1190.00, '2026-05-08 11:11:00', '2026-05-22 17:46:45'),
(3, 2, 'processing', 890.00, '2026-05-12 06:45:00', '2026-05-22 17:46:45'),
(4, 3, 'delivered', 4380.00, '2026-04-20 08:00:00', '2026-05-22 17:46:45'),
(5, 3, 'delivered', 2390.00, '2026-04-05 13:30:00', '2026-05-22 17:46:45'),
(6, 4, 'delivered', 1390.00, '2026-03-15 10:22:00', '2026-05-22 17:46:45'),
(7, 4, 'cancelled', 890.00, '2026-03-10 05:00:00', '2026-05-22 17:46:45'),
(8, 5, 'delivered', 8760.00, '2026-02-28 09:00:00', '2026-05-22 17:46:45'),
(9, 6, 'new', 890.00, '2026-05-13 14:55:00', '2026-05-22 17:46:45'),
(10, 1, 'new', 1600.00, '2026-05-23 23:12:57', '2026-05-23 23:12:57'),
(11, 2, 'new', 5512.00, '2026-05-24 07:49:52', '2026-05-24 07:49:52'),
(12, 2, 'new', 5512.00, '2026-05-24 07:50:46', '2026-05-24 07:50:46'),
(13, 2, 'new', 5512.00, '2026-05-24 07:51:44', '2026-05-24 07:51:44'),
(14, 1, 'new', 1250.00, '2026-06-05 13:25:09', '2026-06-05 13:25:09'),
(15, 1, 'new', 1600.00, '2026-06-06 05:03:41', '2026-06-06 05:03:41'),
(16, 1, 'new', 1600.00, '2026-06-06 05:10:24', '2026-06-06 05:20:46'),
(17, 1, 'new', 1600.00, '2026-06-06 05:21:42', '2026-06-06 05:21:42');

-- --------------------------------------------------------

--
-- Структура таблицы `order_items`
--

CREATE TABLE `order_items` (
  `id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `product_id` int(11) DEFAULT NULL,
  `name` varchar(500) NOT NULL,
  `qty` int(11) DEFAULT 1,
  `price` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп данных таблицы `order_items`
--

INSERT INTO `order_items` (`id`, `order_id`, `product_id`, `name`, `qty`, `price`) VALUES
(1, 1, NULL, 'АК47 с лазером', 1, 2190.00),
(2, 2, NULL, 'Глок автоматический', 1, 1190.00),
(3, 3, NULL, 'Глок с пулями', 1, 890.00),
(4, 4, NULL, 'АК47 с лазером', 2, 2190.00),
(5, 5, NULL, 'Макаров Balody', 1, 1390.00),
(6, 5, NULL, 'Глок с пулями', 1, 890.00),
(7, 6, NULL, 'Макаров Balody', 1, 1390.00),
(8, 7, NULL, 'Глок с пулями', 1, 890.00),
(9, 8, NULL, 'АК47 с лазером', 4, 2190.00),
(10, 9, NULL, 'Глок с пулями', 1, 890.00),
(11, 10, 5, 'Пистолет для пистонов металлический, пугач, серебристый', 1, 1600.00),
(12, 11, 5, 'Пистолет для пистонов металлический, пугач, серебристый', 1, 1600.00),
(13, 11, 10, 'Пистолет детский, Глок с пулями, GLOCK,игрушечный пистолет.', 1, 1412.00),
(14, 11, 9, 'Пистолет детский, Макаров с пулями, C18,игрушечный пистолет.', 1, 2500.00),
(15, 12, 5, 'Пистолет для пистонов металлический, пугач, серебристый', 1, 1600.00),
(16, 12, 10, 'Пистолет детский, Глок с пулями, GLOCK,игрушечный пистолет.', 1, 1412.00),
(17, 12, 9, 'Пистолет детский, Макаров с пулями, C18,игрушечный пистолет.', 1, 2500.00),
(18, 13, 5, 'Пистолет для пистонов металлический, пугач, серебристый', 1, 1600.00),
(19, 13, 10, 'Пистолет детский, Глок с пулями, GLOCK,игрушечный пистолет.', 1, 1412.00),
(20, 13, 9, 'Пистолет детский, Макаров с пулями, C18,игрушечный пистолет.', 1, 2500.00),
(21, 14, 7, 'Игрушечное оружие, пистолет детский Глок, пистолет автоматический с мягкими пулями и вылетающими гильзами, GLOCK', 1, 1250.00),
(22, 15, 5, 'Пистолет для пистонов металлический, пугач, серебристый', 1, 1600.00),
(23, 16, 5, 'Пистолет для пистонов металлический, пугач, серебристый', 1, 1600.00),
(24, 17, 5, 'Пистолет для пистонов металлический, пугач, серебристый', 1, 1600.00);

-- --------------------------------------------------------

--
-- Структура таблицы `payments`
--

CREATE TABLE `payments` (
  `id` int(11) NOT NULL,
  `order_id` int(11) NOT NULL,
  `payment_id` varchar(100) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `status` enum('pending','succeeded','cancelled','refunded') DEFAULT 'pending',
  `payment_method` varchar(50) DEFAULT 'bank_card',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп данных таблицы `payments`
--

INSERT INTO `payments` (`id`, `order_id`, `payment_id`, `amount`, `status`, `payment_method`, `created_at`, `updated_at`) VALUES
(1, 1, 'sim_test_001', 2190.00, 'succeeded', 'bank_card', '2026-05-22 17:46:45', '2026-05-22 17:46:45'),
(2, 2, 'sim_test_002', 1190.00, 'succeeded', 'sbp', '2026-05-22 17:46:45', '2026-05-22 17:46:45'),
(3, 3, 'sim_test_003', 890.00, 'pending', 'bank_card', '2026-05-22 17:46:45', '2026-05-22 17:46:45'),
(4, 12, 'sim_6a12add967001', 5512.00, 'pending', 'bank_card', '2026-05-24 07:50:49', '2026-05-24 07:50:49'),
(5, 12, 'sim_6a12ae0417917', 5512.00, 'pending', 'sbp', '2026-05-24 07:51:32', '2026-05-24 07:51:32'),
(6, 13, 'sim_6a12ae125ef4e', 5512.00, 'pending', 'cash', '2026-05-24 07:51:46', '2026-05-24 07:51:46');

-- --------------------------------------------------------

--
-- Структура таблицы `products`
--

CREATE TABLE `products` (
  `id` int(11) NOT NULL,
  `name` varchar(500) NOT NULL,
  `category` varchar(50) NOT NULL DEFAULT 'pistols',
  `price` decimal(10,2) NOT NULL,
  `old_price` decimal(10,2) DEFAULT NULL,
  `image` varchar(500) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `rating` decimal(2,1) DEFAULT 4.5,
  `reviews` int(11) DEFAULT 0,
  `stock` int(11) DEFAULT 10,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп данных таблицы `products`
--

INSERT INTO `products` (`id`, `name`, `category`, `price`, `old_price`, `image`, `description`, `rating`, `reviews`, `stock`, `created_at`, `updated_at`) VALUES
(5, 'Пистолет для пистонов металлический, пугач, серебристый', 'pistols', 1600.00, 2100.00, 'https://cdn1.ozone.ru/s3/multimedia-1-c/7441887144.jpg', 'Артикул Ozon: пугач серый. Импортировано с Ozon.', 4.5, 0, 3, '2026-05-22 18:38:45', '2026-06-06 05:21:42'),
(7, 'Игрушечное оружие, пистолет детский Глок, пистолет автоматический с мягкими пулями и вылетающими гильзами, GLOCK', 'rifles', 1250.00, NULL, 'https://cdn1.ozone.ru/s3/multimedia-1-p/9250124137.jpg', 'Артикул Ozon: зеленый. Импортировано с Ozon.', 4.5, 0, 0, '2026-05-22 18:38:45', '2026-06-06 05:21:03'),
(9, 'Пистолет детский, Макаров с пулями, C18,игрушечный пистолет.', 'pistols', 2500.00, NULL, 'https://cdn1.ozone.ru/s3/multimedia-1-1/9293648689.jpg', 'Артикул Ozon: макаров. Импортировано с Ozon.', 4.5, 0, 184, '2026-05-22 18:38:45', '2026-06-06 05:01:37'),
(10, 'Пистолет детский, Глок с пулями, GLOCK,игрушечный пистолет.', 'pistols', 1412.00, NULL, 'https://cdn1.ozone.ru/s3/multimedia-1-k/9032243096.jpg', 'Артикул Ozon: глок 18 черный. Импортировано с Ozon.', 4.5, 0, 8, '2026-05-22 18:38:45', '2026-06-05 13:20:08'),
(12, 'Пистолет для пистонов металлический, пугач, черный', 'pistols', 1071.00, 2100.00, 'https://cdn1.ozone.ru/s3/multimedia-u/6723994602.jpg', 'Артикул Ozon: черный вовин. Импортировано с Ozon.', 4.5, 0, 21, '2026-05-22 18:38:45', '2026-06-06 05:21:05'),
(17, 'Пистолет детский, Глок с пулями, GLOCK,пневматический пистолет.', 'pistols', 1900.00, 0.00, 'https://cdn1.ozone.ru/s3/multimedia-1-k/9032243096.jpg', 'Артикул Ozon: глок 18 черный | Магазин 2', 4.5, 0, 0, '2026-05-22 18:48:19', '2026-05-24 03:14:21'),
(18, 'Пистолет для пистонов металлический, пугач, револьвер бронзовый', 'pistols', 840.00, 2100.00, 'https://cdn1.ozone.ru/s3/multimedia-1-d/7087176121.jpg', 'Артикул Ozon: 12479934 | Магазин 2', 4.5, 0, 98, '2026-05-22 18:48:19', '2026-06-06 05:17:30'),
(20, 'Пистолет для пистонов металлический, пугач, бронзовый', 'pistols', 820.00, 2100.00, 'https://cdn1.ozone.ru/s3/multimedia-1-a/7441886782.jpg', 'Артикул Ozon: Пугач бронза | Магазин 2', 4.5, 0, 913, '2026-05-22 18:48:19', '2026-06-06 05:17:30'),
(23, 'Пульки 6мм 800шт для пневматического детского оружия в рожке', 'pistols', 500.00, 0.00, 'https://cdn1.ozone.ru/s3/multimedia-1-y/6907469830.jpg', 'Артикул Ozon: пульки зеленые | Магазин 2', 4.5, 0, 1, '2026-05-22 18:48:19', '2026-05-22 18:48:19'),
(25, 'Игрушечный автомат АК47 с лазером / Детское оружие на пульках / игрушка Калашников стреляющий пулями ( Калаш) + ПУЛЬКИ 6мм И ЛАЗЕР В ПОДАРОК!', 'rifles', 1800.00, 0.00, 'https://cdn1.ozone.ru/s3/multimedia-1-a/9101304622.jpg', 'Ozon: коричневый калаш | Магазин 1 — ИП Зорина', 4.5, 0, 0, '2026-05-24 07:55:35', '2026-06-06 05:21:05');

-- --------------------------------------------------------

--
-- Структура таблицы `stats_monthly`
--

CREATE TABLE `stats_monthly` (
  `id` int(11) NOT NULL,
  `month` tinyint(4) NOT NULL,
  `year` smallint(6) NOT NULL,
  `revenue` decimal(12,2) DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп данных таблицы `stats_monthly`
--

INSERT INTO `stats_monthly` (`id`, `month`, `year`, `revenue`) VALUES
(1, 1, 2026, 12000.00),
(2, 2, 2026, 19500.00),
(3, 3, 2026, 8700.00),
(4, 4, 2026, 25300.00),
(5, 5, 2026, 49936.00),
(6, 6, 2026, 24250.00),
(7, 7, 2026, 42100.00),
(8, 8, 2026, 38600.00),
(9, 9, 2026, 55400.00),
(10, 10, 2026, 48900.00),
(11, 11, 2026, 62700.00),
(12, 12, 2026, 71000.00);

-- --------------------------------------------------------

--
-- Структура таблицы `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('admin','user') DEFAULT 'user',
  `status` enum('new','active','vip') DEFAULT 'new',
  `login_attempts` int(11) DEFAULT 0,
  `locked_until` datetime DEFAULT NULL,
  `reset_code` varchar(6) DEFAULT NULL,
  `reset_expires` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Дамп данных таблицы `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `password_hash`, `role`, `status`, `login_attempts`, `locked_until`, `reset_code`, `reset_expires`, `created_at`) VALUES
(1, 'Администратор', 'admin@vrarms.ru', '$2y$10$Y.TjhzkxkwdxXOvaeAnuGOj4d31VA7JHtMBVI4tpqd9yipDu8EiAy', 'admin', 'active', 0, '2026-06-06 07:22:26', NULL, NULL, '2026-05-22 17:46:45'),
(2, 'Иван Иванов', 'ivan@mail.ru', '$2y$10$4vQiRmZI9jyfCVkTgRbMI.UgOw/6zaqu8DW0UL4MCg19cYEp/bGU6', 'user', 'active', 0, NULL, NULL, NULL, '2026-05-22 17:46:45'),
(3, 'Александр К.', 'alex@mail.ru', '$2y$10$SN/l0NI6BrxhU.t.O32TkunvnF1p8fBjbuH/Oqh3vtPCUHveZ2igq', 'user', 'active', 0, NULL, NULL, NULL, '2026-05-22 17:46:45'),
(4, 'Мария П.', 'masha@gmail.com', '$2y$10$m1mIHwmO98OEZ0vyB/nK9.weOeFSIRdKW1st9FKPDSUefiKsYfc4S', 'user', 'active', 0, NULL, NULL, NULL, '2026-05-22 17:46:45'),
(5, 'Дмитрий С.', 'dmitry@yandex.ru', '$2y$10$waWQk8cDWwXdkwYIqAjcaey80UK3PJjR4bdN.ZxY7AG9ZEBU8QCM6', 'user', 'vip', 0, NULL, NULL, NULL, '2026-05-22 17:46:45'),
(6, 'Ольга Н.', 'olga@mail.ru', '$2y$10$SHDULjR2jMXEwZUTlKHd5uskbu.D2D6/q3osE5SACqWVJEoS1xE3.', 'user', 'new', 0, NULL, NULL, NULL, '2026-05-22 17:46:45');

--
-- Индексы сохранённых таблиц
--

--
-- Индексы таблицы `chat_messages`
--
ALTER TABLE `chat_messages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Индексы таблицы `orders`
--
ALTER TABLE `orders`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Индексы таблицы `order_items`
--
ALTER TABLE `order_items`
  ADD PRIMARY KEY (`id`),
  ADD KEY `order_id` (`order_id`),
  ADD KEY `product_id` (`product_id`);

--
-- Индексы таблицы `payments`
--
ALTER TABLE `payments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_payment_id` (`payment_id`),
  ADD KEY `order_id` (`order_id`);

--
-- Индексы таблицы `products`
--
ALTER TABLE `products`
  ADD PRIMARY KEY (`id`);

--
-- Индексы таблицы `stats_monthly`
--
ALTER TABLE `stats_monthly`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_month_year` (`month`,`year`);

--
-- Индексы таблицы `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_email` (`email`);

--
-- AUTO_INCREMENT для сохранённых таблиц
--

--
-- AUTO_INCREMENT для таблицы `chat_messages`
--
ALTER TABLE `chat_messages`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT для таблицы `orders`
--
ALTER TABLE `orders`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=18;

--
-- AUTO_INCREMENT для таблицы `order_items`
--
ALTER TABLE `order_items`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=25;

--
-- AUTO_INCREMENT для таблицы `payments`
--
ALTER TABLE `payments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT для таблицы `products`
--
ALTER TABLE `products`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=27;

--
-- AUTO_INCREMENT для таблицы `stats_monthly`
--
ALTER TABLE `stats_monthly`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- AUTO_INCREMENT для таблицы `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- Ограничения внешнего ключа сохраненных таблиц
--

--
-- Ограничения внешнего ключа таблицы `chat_messages`
--
ALTER TABLE `chat_messages`
  ADD CONSTRAINT `chat_messages_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Ограничения внешнего ключа таблицы `orders`
--
ALTER TABLE `orders`
  ADD CONSTRAINT `orders_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Ограничения внешнего ключа таблицы `order_items`
--
ALTER TABLE `order_items`
  ADD CONSTRAINT `order_items_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `order_items_ibfk_2` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL;

--
-- Ограничения внешнего ключа таблицы `payments`
--
ALTER TABLE `payments`
  ADD CONSTRAINT `payments_ibfk_1` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
