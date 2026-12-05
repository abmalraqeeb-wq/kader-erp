<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$dbFile = __DIR__ . '/db.php';
if (!file_exists($dbFile)) {
    die("Configuration missing! Please copy <code>config/db.example.php</code> to <code>config/db.php</code> on your cPanel server and set your MySQL credentials.");
}
require_once $dbFile;

function requireLogin(): array {
    if (empty($_SESSION['user'])) {
        header('Location: login.php');
        exit;
    }
    return $_SESSION['user'];
}

function hasRole(array $roles): bool {
    return isset($_SESSION['user']['role']) && in_array($_SESSION['user']['role'], $roles, true);
}

function generateVoucherNo(PDO $pdo): string {
    $prefix = 'VCH-' . date('Ymd') . '-';
    $stmt = $pdo->prepare("SELECT voucher_no FROM transactions WHERE voucher_no LIKE ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$prefix . '%']);
    $last = $stmt->fetchColumn();
    $num = $last ? ((int)substr($last, -4) + 1) : 1;
    return $prefix . str_pad((string)$num, 4, '0', STR_PAD_LEFT);
}

function generateCargoCode(PDO $pdo): string {
    $prefix = 'CRG-' . date('Ymd') . '-';
    $stmt = $pdo->prepare("SELECT cargo_code FROM cargo_bookings WHERE cargo_code LIKE ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$prefix . '%']);
    $last = $stmt->fetchColumn();
    $num = $last ? ((int)substr($last, -4) + 1) : 1;
    return $prefix . str_pad((string)$num, 4, '0', STR_PAD_LEFT);
}

function getOrCreateCustomer(PDO $pdo, string $name, string $phone, string $sector): int {
    $phone = trim($phone);
    $stmt = $pdo->prepare("SELECT id FROM customers WHERE phone = ? LIMIT 1");
    $stmt->execute([$phone]);
    $existingId = $stmt->fetchColumn();
    if ($existingId) {
        return (int)$existingId;
    }

    $lastCode = $pdo->query("SELECT customer_code FROM customers ORDER BY id DESC LIMIT 1")->fetchColumn();
    $nextNum = $lastCode ? ((int)substr($lastCode, 5) + 1) : 1;
    $custCode = 'CUST-' . str_pad((string)$nextNum, 4, '0', STR_PAD_LEFT);

    $ins = $pdo->prepare("INSERT INTO customers (customer_code, name, phone, sector) VALUES (?, ?, ?, ?)");
    $ins->execute([$custCode, trim($name), $phone, $sector]);
    return (int)$pdo->lastInsertId();
}

function logAudit(PDO $pdo, int $userId, string $action, string $table, int $targetId, string $details = ''): void {
    $stmt = $pdo->prepare("INSERT INTO audit_logs (user_id, action, target_table, target_id, details) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$userId, $action, $table, $targetId, $details]);
}
