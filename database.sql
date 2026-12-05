CREATE DATABASE IF NOT EXISTS `travel_cargo_erp` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `travel_cargo_erp`;

-- ১. ইউজার ও রোল পারমিশন
CREATE TABLE `users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(100) NOT NULL,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'cashier', 'staff') NOT NULL DEFAULT 'staff',
  `status` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ডিফল্ট অ্যাডমিন (Username: admin | Password: password)
INSERT INTO `users` (`name`, `username`, `password_hash`, `role`) VALUES
('Super Admin', 'admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin');

-- ২. অ্যাকাউন্ট ও ওয়ালেট
CREATE TABLE `accounts` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `account_name` VARCHAR(100) NOT NULL,
  `account_type` ENUM('cash', 'bank', 'portal_wallet') NOT NULL DEFAULT 'cash',
  `balance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO `accounts` (`account_name`, `account_type`, `balance`) VALUES
('Main Cash Counter', 'cash', 0.00),
('Al Rajhi Bank', 'bank', 0.00),
('Ticketing Portal Wallet', 'portal_wallet', 0.00);

-- ৩. সাপ্লায়ার কোম্পানি
CREATE TABLE `suppliers` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `supplier_name` VARCHAR(150) NOT NULL,
  `sector` ENUM('Ticket', 'Cargo', 'Remittance', 'Others') NOT NULL DEFAULT 'Ticket',
  `phone` VARCHAR(30) DEFAULT NULL,
  `due_balance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ৪. কাস্টমার ও ইউনিক ID
CREATE TABLE `customers` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `customer_code` VARCHAR(20) NOT NULL UNIQUE,
  `name` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(30) NOT NULL UNIQUE,
  `sector` ENUM('Ticket', 'Cargo', 'Remittance', 'Others') NOT NULL DEFAULT 'Others',
  `due_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ৫. মূল লেনদেন (Cash In, Expense, Ticket, Cargo, Remittance)
CREATE TABLE `transactions` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `voucher_no` VARCHAR(30) NOT NULL UNIQUE,
  `tx_type` ENUM('cash_in', 'expense') NOT NULL,
  `sector` ENUM('Ticket', 'Cargo', 'Remittance', 'Due_Collection', 'Others') NOT NULL DEFAULT 'Others',
  `account_id` INT NOT NULL,
  `customer_id` INT DEFAULT NULL,
  `supplier_id` INT DEFAULT NULL,
  `total_amount` DECIMAL(12,2) NOT NULL,
  `paid_amount` DECIMAL(12,2) NOT NULL,
  `due_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `meta_json` JSON DEFAULT NULL,
  `note` TEXT DEFAULT NULL,
  `created_by` INT NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`account_id`) REFERENCES `accounts`(`id`),
  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`supplier_id`) REFERENCES `suppliers`(`id`) ON DELETE SET NULL
);

-- ৬. কার্গো বুকিং ও বস্তা/ব্যাগেজ সিরিয়াল
CREATE TABLE `cargo_bookings` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `cargo_code` VARCHAR(30) NOT NULL UNIQUE,
  `transaction_id` INT NOT NULL,
  `customer_id` INT NOT NULL,
  `destination` VARCHAR(150) NOT NULL,
  `total_bags` INT NOT NULL DEFAULT 1,
  `total_weight` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`transaction_id`) REFERENCES `transactions`(`id`) ON DELETE CASCADE
);

CREATE TABLE `cargo_bags` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `cargo_booking_id` INT NOT NULL,
  `bag_serial` VARCHAR(20) NOT NULL,
  `weight_kg` DECIMAL(8,2) DEFAULT 0.00,
  FOREIGN KEY (`cargo_booking_id`) REFERENCES `cargo_bookings`(`id`) ON DELETE CASCADE
);

-- ৭. ডকুমেন্ট আপলোড (পাসপোর্ট/আকামা/টিকিট)
CREATE TABLE `documents` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `customer_id` INT NOT NULL,
  `doc_type` VARCHAR(50) NOT NULL,
  `file_path` VARCHAR(255) NOT NULL,
  `uploaded_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE
);

-- ৮. এডিট/ডিলিট অডিট লগ
CREATE TABLE `audit_logs` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL,
  `action` VARCHAR(50) NOT NULL,
  `target_table` VARCHAR(50) NOT NULL,
  `target_id` INT NOT NULL,
  `details` TEXT,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
