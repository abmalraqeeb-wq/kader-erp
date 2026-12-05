<?php
// Rename this file to config/db.php on your cPanel server
define('DB_HOST', 'localhost');
define('DB_NAME', 'your_cpanel_dbname');
define('DB_USER', 'your_cpanel_dbuser');
define('DB_PASS', 'your_cpanel_dbpass');

define('COMPANY_NAME', 'Travel, Cargo & Remittance ERP');
define('COMPANY_PHONE', '+966500000000');
define('COMPANY_ADDRESS', 'Riyadh, Kingdom of Saudi Arabia');
define('WHATSAPP_API_URL', ''); // Optional: WhatsApp Cloud API Endpoint
define('WHATSAPP_TOKEN', '');   // Optional: WhatsApp Cloud API Bearer Token

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    die("Database Connection Failed: " . htmlspecialchars($e->getMessage()));
}
