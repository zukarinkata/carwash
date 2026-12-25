<?php
require __DIR__ . '/../includes/config.php';
try {
    $pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $cols = $pdo->query("SHOW COLUMNS FROM `services` LIKE 'requires_manual_price'")->fetchAll();
    if (!$cols) {
        $pdo->exec("ALTER TABLE `services` ADD COLUMN `requires_manual_price` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_active`");
        echo "column added\n";
    } else {
        echo "column already exists\n";
    }
    $pdo->exec("UPDATE `services` SET `requires_manual_price` = 1 WHERE `service_name` = 'صافکاری و نقاشی'");
    foreach ($pdo->query('SELECT service_id, service_name, requires_manual_price FROM `services`') as $r) {
        echo json_encode($r, JSON_UNESCAPED_UNICODE), "\n";
    }
} catch (Exception $e) {
    echo 'ERROR: ', $e->getMessage(), "\n";
}
