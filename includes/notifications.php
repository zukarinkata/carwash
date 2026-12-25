<?php
/**
 * سیستم نوتیفیکیشن درون‌برنامه‌ای پنل ادمین.
 * نوتیفیکیشن‌ها هنگام رزرو نوبت، پرداخت، و رویدادهای مهم دیگر ذخیره شده
 * و در آیکون زنگ هدر پنل نمایش داده می‌شوند.
 */

/**
 * افزودن یک نوتیفیکیشن جدید.
 */
function addNotification(string $type, string $title, ?string $body = null, ?string $link = null): bool {
    if (!isset($GLOBALS['pdo'])) return false;
    try {
        $stmt = $GLOBALS['pdo']->prepare(
            'INSERT INTO notifications (type, title, body, link) VALUES (?, ?, ?, ?)'
        );
        return $stmt->execute([$type, $title, $body, $link]);
    } catch (Throwable $e) {
        // اگر جدول وجود نداشت، خودکار بساز
        if (strpos($e->getMessage(), 'Table') !== false) {
            ensureNotificationsTable();
            try {
                $stmt = $GLOBALS['pdo']->prepare(
                    'INSERT INTO notifications (type, title, body, link) VALUES (?, ?, ?, ?)'
                );
                return $stmt->execute([$type, $title, $body, $link]);
            } catch (Throwable $e2) {
                error_log('addNotification retry error: ' . $e2->getMessage());
            }
        }
        error_log('addNotification error: ' . $e->getMessage());
        return false;
    }
}

/**
 * دریافت تعداد نوتیفیکیشن‌های خوانده‌نشده.
 */
function getUnreadNotificationCount(): int {
    if (!isset($GLOBALS['pdo'])) return 0;
    try {
        $v = $GLOBALS['pdo']->query('SELECT COUNT(*) FROM notifications WHERE is_read = 0')->fetchColumn();
        return (int)$v;
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * دریافت آخرین نوتیفیکیشن‌ها (برای dropdown).
 * @param int $limit حداکثر تعداد
 * @return array
 */
function getRecentNotifications(int $limit = 20): array {
    if (!isset($GLOBALS['pdo'])) return [];
    try {
        $limit = max(1, min(100, $limit));
        $stmt = $GLOBALS['pdo']->query("SELECT * FROM notifications ORDER BY created_at DESC LIMIT {$limit}");
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * چک کردن وجود جدول notifications و ساخت خودکار در صورت عدم وجود.
 */
function ensureNotificationsTable(): void {
    if (!isset($GLOBALS['pdo'])) return;
    try {
        $GLOBALS['pdo']->exec("CREATE TABLE IF NOT EXISTS `notifications` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `type` VARCHAR(50) NOT NULL DEFAULT 'info',
            `title` VARCHAR(255) NOT NULL,
            `body` TEXT,
            `link` VARCHAR(500) DEFAULT NULL,
            `is_read` TINYINT(1) DEFAULT 0,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_notifications_type` (`type`),
            INDEX `idx_notifications_read` (`is_read`),
            INDEX `idx_notifications_created` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) {
        // ignore
    }
}

/**
 * علامت‌گذاری یک نوتیفیکیشن به عنوان خوانده‌شده.
 */
function markNotificationRead(int $id): bool {
    if (!isset($GLOBALS['pdo'])) return false;
    try {
        $stmt = $GLOBALS['pdo']->prepare('UPDATE notifications SET is_read = 1 WHERE id = ?');
        return $stmt->execute([$id]);
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * علامت‌گذاری تمام نوتیفیکیشن‌ها به عنوان خوانده‌شده.
 */
function markAllNotificationsRead(): bool {
    if (!isset($GLOBALS['pdo'])) return false;
    try {
        $GLOBALS['pdo']->exec('UPDATE notifications SET is_read = 1 WHERE is_read = 0');
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * حذف نوتیفیکیشن‌های قدیمی‌تر از X روز.
 */
function cleanupOldNotifications(int $days = 30): bool {
    if (!isset($GLOBALS['pdo'])) return false;
    try {
        $GLOBALS['pdo']->prepare('DELETE FROM notifications WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)')->execute([$days]);
        return true;
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * افزودن نوتیفیکیشن رزرو جدید (برای فراخوانی از bot_controller).
 */
function notifyNewBooking(int $appointmentId, string $customerName, string $phone, string $plate, string $dateLabel, string $time, string $services): bool {
    $title = "📅 نوبت رزرو شده جدید";
    $body = "👤 {$customerName}\n📞 {$phone}\n🚗 {$plate}\n📅 {$dateLabel}\n⏰ {$time}\n🛠 {$services}";
    $link = 'appointments.php';
    return addNotification('booking', $title, $body, $link);
}

/**
 * افزودن نوتیفیکیشن لغو نوبت.
 */
function notifyCancelledBooking(string $customerName, string $plate, string $dateLabel, string $time): bool {
    $title = "❌ لغو نوبت";
    $body = "👤 {$customerName}\n🚗 {$plate}\n📅 {$dateLabel}\n⏰ {$time}";
    $link = 'appointments.php';
    return addNotification('booking_cancel', $title, $body, $link);
}

/**
 * افزودن نوتیفیکیشن پرداخت جدید.
 */
function notifyPayment(string $customerName, string $plate, string $amount): bool {
    $title = "💰 پرداخت جدید";
    $body = "👤 {$customerName}\n🚗 {$plate}\nمبلغ: {$amount} تومان";
    $link = 'reports.php';
    return addNotification('payment', $title, $body, $link);
}
