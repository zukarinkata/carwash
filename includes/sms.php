<?php
require_once __DIR__ . '/config.php';

function closeSmsCurlHandle($ch): void {
    if (PHP_VERSION_ID < 80500) {
        curl_close($ch);
    }
}

/**
 * آیا ارسال پیامک فعال است؟ (بر اساس تنظیمات)
 */
function isSmsEnabled(): bool {
    if (!isset($GLOBALS['pdo'])) return false;
    $stmt = $GLOBALS['pdo']->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
    $stmt->execute(['sms_enabled']);
    $val = $stmt->fetchColumn();
    return $val === '1';
}

/**
 * ارسال پیامک verify/lookup به کاوه‌نگار (تابع کمکی مشترک).
 *
 * @param string $receptor شماره موبایل گیرنده
 * @param string $template نام الگوی کاوه‌نگار
 * @param array  $tokens   توکن‌ها به‌ترتیب (token, token2, token3, ...)
 * @return bool موفقیت
 */
function sendKavenegarVerify(string $receptor, string $template, array $tokens = []): bool {
    if (empty($receptor)) return false;
    if (!isSmsEnabled()) {
        error_log('SMS skipped (sms_enabled=0): ' . $template . ' to ' . $receptor);
        return false;
    }

    if (!defined('SMS_API_KEY') || !defined('SMS_SENDER')) {
        error_log('تنظیمات پیامک (SMS) در config.php کامل نیست.');
        return false;
    }

    $apiKey = SMS_API_KEY;

    $data = [
        'receptor' => $receptor,
        'template' => $template,
    ];
    // کاوه‌نگار تا ۱۰ توکن پشتیبانی می‌کند: token, token2, ..., token10
    for ($i = 0; $i < 10; $i++) {
        $key = $i === 0 ? 'token' : 'token' . ($i + 1);
        $data[$key] = $tokens[$i] ?? '';
    }

    $url = "https://api.kavenegar.com/v1/{$apiKey}/verify/lookup.json";
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 8);
    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    closeSmsCurlHandle($ch);

    if ($response === false) {
        error_log('خطا در ارسال پیامک (' . $template . '): ' . $curlError);
        return false;
    }

    $json = json_decode($response, true);
    if (isset($json['return']['status']) && $json['return']['status'] == 200) {
        return true;
    }

    error_log('خطا در ارسال پیامک (' . $template . '): ' . print_r($json, true));
    return false;
}

/**
 * ارسال پیامک خوش‌آمدگویی به مشتری
 */
function sendWelcomeSms(array $car, string $entryTime, ?string $estimatedTime = null): bool {
    if (empty($car['phone_number'])) return false;
    if (!defined('SMS_WELCOME_TEMPLATE')) {
        error_log('تنظیمات پیامک (SMS_WELCOME_TEMPLATE) در config.php کامل نیست.');
        return false;
    }
    return sendKavenegarVerify(
        $car['phone_number'],
        SMS_WELCOME_TEMPLATE,
        [$entryTime, $estimatedTime ?? '']
    );
}

/**
 * ارسال پیامک آماده شدن خودرو
 */
function sendReadySms(array $visit): bool {
    if (empty($visit['phone_number'])) return false;
    if (!defined('SMS_READY_TEMPLATE')) {
        error_log('تنظیمات پیامک (SMS_READY_TEMPLATE) در config.php کامل نیست.');
        return false;
    }
    $readyTime = date('H:i');
    return sendKavenegarVerify(
        $visit['phone_number'],
        SMS_READY_TEMPLATE,
        [$visit['plate_number'] ?? '', $readyTime]
    );
}
