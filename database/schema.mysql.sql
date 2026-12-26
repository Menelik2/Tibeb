-- Tebeb Design — MySQL / MariaDB Schema (for XAMPP, cPanel, or production MySQL)
CREATE DATABASE IF NOT EXISTS `tibeb_design` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `tibeb_design`;

CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(190) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `phone` VARCHAR(40) DEFAULT '',
    `role` ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `collections` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `slug` VARCHAR(120) NOT NULL UNIQUE,
    `title` VARCHAR(180) NOT NULL,
    `season` VARCHAR(32) NOT NULL DEFAULT 'SS26',
    `subtitle` VARCHAR(255) NOT NULL DEFAULT '',
    `description` TEXT NOT NULL,
    `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
    `sort_order` INT NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `looks` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `collection_id` INT UNSIGNED NOT NULL,
    `look_number` INT NOT NULL,
    `slug` VARCHAR(120) NOT NULL UNIQUE,
    `title` VARCHAR(180) NOT NULL,
    `subtitle` VARCHAR(255) NOT NULL DEFAULT '',
    `description` TEXT NOT NULL,
    `weaver_origin` VARCHAR(180) NOT NULL DEFAULT 'Addis Ababa, Ethiopia',
    `fabric` VARCHAR(255) NOT NULL DEFAULT 'Handwoven Shemma Cotton & Silk Tibeb',
    `image_url` VARCHAR(255) NOT NULL,
    `sort_order` INT NOT NULL DEFAULT 0,
    `is_published` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_looks_collection` (`collection_id`, `sort_order`),
    CONSTRAINT `fk_looks_collection` FOREIGN KEY (`collection_id`) REFERENCES `collections`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `products` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `sku` VARCHAR(64) NOT NULL UNIQUE,
    `slug` VARCHAR(160) NOT NULL UNIQUE,
    `name` VARCHAR(200) NOT NULL,
    `category` ENUM('clothing', 'accessories', 'beauty') NOT NULL,
    `subcategory` VARCHAR(100) NOT NULL DEFAULT '',
    `price_cents` INT UNSIGNED NOT NULL,
    `compare_at_cents` INT UNSIGNED DEFAULT NULL,
    `stock_qty` INT NOT NULL DEFAULT 10,
    `sizes_json` TEXT NOT NULL,
    `color` VARCHAR(80) NOT NULL DEFAULT 'Ivory',
    `fabric` VARCHAR(200) NOT NULL DEFAULT '100% Handwoven Ethiopian Cotton',
    `origin` VARCHAR(160) NOT NULL DEFAULT 'Addis Ababa Atelier',
    `short_description` VARCHAR(255) NOT NULL DEFAULT '',
    `description` TEXT NOT NULL,
    `image_url` VARCHAR(255) NOT NULL,
    `hover_image_url` VARCHAR(255) DEFAULT '',
    `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_products_category` (`category`, `is_active`)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `look_products` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `look_id` INT UNSIGNED NOT NULL,
    `product_id` INT UNSIGNED NOT NULL,
    `sort_order` INT NOT NULL DEFAULT 0,
    UNIQUE KEY `uk_look_product` (`look_id`, `product_id`),
    CONSTRAINT `fk_lp_look` FOREIGN KEY (`look_id`) REFERENCES `looks`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_lp_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `cart_items` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `session_token` VARCHAR(128) NOT NULL,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `product_id` INT UNSIGNED NOT NULL,
    `size` VARCHAR(24) NOT NULL DEFAULT 'M',
    `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_cart_item` (`session_token`, `product_id`, `size`),
    INDEX `idx_cart_session` (`session_token`),
    CONSTRAINT `fk_cart_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_cart_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `wishlists` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `session_token` VARCHAR(128) NOT NULL,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `product_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uk_wishlist_item` (`session_token`, `product_id`),
    INDEX `idx_wishlist_session` (`session_token`),
    CONSTRAINT `fk_wish_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_wish_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `orders` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `order_number` VARCHAR(48) NOT NULL UNIQUE,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `session_token` VARCHAR(128) NOT NULL,
    `customer_name` VARCHAR(160) NOT NULL,
    `customer_email` VARCHAR(190) NOT NULL,
    `customer_phone` VARCHAR(60) NOT NULL,
    `shipping_address` TEXT NOT NULL,
    `shipping_city` VARCHAR(120) NOT NULL,
    `shipping_country` VARCHAR(120) NOT NULL DEFAULT 'Ethiopia',
    `payment_method` VARCHAR(40) NOT NULL DEFAULT 'card',
    `notes` TEXT,
    `subtotal_cents` INT UNSIGNED NOT NULL,
    `shipping_cents` INT UNSIGNED NOT NULL DEFAULT 0,
    `total_cents` INT UNSIGNED NOT NULL,
    `status` ENUM('pending','confirmed','tailoring','shipped','delivered','cancelled') NOT NULL DEFAULT 'pending',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_orders_user` (`user_id`, `created_at`),
    CONSTRAINT `fk_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `order_items` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `order_id` INT UNSIGNED NOT NULL,
    `product_id` INT UNSIGNED DEFAULT NULL,
    `product_name` VARCHAR(200) NOT NULL,
    `sku` VARCHAR(64) NOT NULL,
    `size` VARCHAR(24) NOT NULL DEFAULT 'M',
    `unit_price_cents` INT UNSIGNED NOT NULL,
    `quantity` INT UNSIGNED NOT NULL,
    `line_total_cents` INT UNSIGNED NOT NULL,
    `image_url` VARCHAR(255) DEFAULT '',
    CONSTRAINT `fk_oi_order` FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_oi_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS `newsletter_subscribers` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `email` VARCHAR(190) NOT NULL UNIQUE,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
