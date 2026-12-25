<?php
// اضافه کردن config.php برای دسترسی به BASE_URL و سایر ثابت‌ها
if (!defined('BASE_URL')) {
    require_once __DIR__ . '/config.php';
}
session_start();

function csrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * نرمال‌سازی ورودی عددی: تبدیل ارقام فارسی/عربی به انگلیسی و حذف جداکننده هزارگان.
 * برای جلوگیری از خطای «value is not valid» هنگام تایپ با کیبورد فارسی.
 */
function normalizeNumericInput(mixed $value): string {
    $value = (string)($value ?? '');
    $fa = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    $ar = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
    $en = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
    $value = str_replace($fa, $en, $value);
    $value = str_replace($ar, $en, $value);
    $value = str_replace('٫', '.', $value);
    return preg_replace('/[,،٬\s]/u', '', $value) ?? '';
}

function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') . '">';
}

function csrfMetaTag(): string {
    return '<meta name="csrf-token" content="' . htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') . '">';
}

function setFlash(string $type, string $message): void {
    $_SESSION['flash_messages'][] = [
        'type' => in_array($type, ['success', 'error', 'info', 'warning'], true) ? $type : 'info',
        'message' => $message,
    ];
}

function consumeFlashMessages(): array {
    $messages = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);
    return is_array($messages) ? $messages : [];
}

function getRawRequestBody(): string {
    static $raw = null;
    if ($raw === null) {
        $raw = file_get_contents('php://input') ?: '';
    }
    return $raw;
}

function requestCsrfToken(): string {
    $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if ($headerToken !== '') {
        return $headerToken;
    }

    $postToken = $_POST['csrf_token'] ?? '';
    if ($postToken !== '') {
        return $postToken;
    }

    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') !== false) {
        $json = json_decode(getRawRequestBody(), true);
        if (is_array($json) && !empty($json['csrf_token'])) {
            return (string)$json['csrf_token'];
        }
    }

    return '';
}

function isMutatingRequest(): bool {
    return in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['POST', 'PUT', 'PATCH', 'DELETE'], true);
}

function wantsJsonResponse(): bool {
    return str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') ||
        str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') ||
        (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest') ||
        str_starts_with(basename($_SERVER['SCRIPT_NAME'] ?? ''), 'api_');
}

function failCsrf(): void {
    if (wantsJsonResponse()) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'msg' => 'توکن امنیتی نامعتبر است. صفحه را دوباره بارگذاری کنید.'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    setFlash('error', 'درخواست امنیتی نامعتبر است. صفحه را دوباره بارگذاری کنید و دوباره تلاش کنید.');
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

function verifyCsrf(): void {
    if (!isMutatingRequest()) {
        return;
    }
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $requestToken = requestCsrfToken();
    if ($sessionToken === '' || $requestToken === '' || !hash_equals($sessionToken, $requestToken)) {
        failCsrf();
    }
}

/**
 * آیا کاربر وارد شده است؟
 */
function isLoggedIn(): bool {
    return isset($_SESSION['user_id']);
}

/**
 * اطلاعات کاربر جاری
 */
function getCurrentUser(): ?array {
    return $_SESSION['user'] ?? null;
}

/**
 * نقش کاربر جاری
 */
function getCurrentRole(): string {
    return $_SESSION['role'] ?? '';
}

/**
 * بررسی نقش‌ها
 */
function isAdmin(): bool {
    return getCurrentRole() === 'admin';
}

function isOperator(): bool {
    return in_array(getCurrentRole(), ['admin', 'operator']);
}

function isTechnician(): bool {
    return in_array(getCurrentRole(), ['admin', 'technician']);
}

function isAccountant(): bool {
    return in_array(getCurrentRole(), ['admin', 'accountant']);
}

/**
 * هدایت در صورت عدم ورود
 */
function requireLogin(): void {
    if (!isLoggedIn()) {
        setFlash('info', 'برای ادامه ابتدا وارد سامانه شوید.');
        header('Location: ' . BASE_URL . '/login.php');
        exit;
    }
    verifyCsrf();
}

/**
 * هدایت‌های اجباری بر اساس نقش
 */
function denyRoleAccess(): void {
    if (wantsJsonResponse()) {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'msg' => 'دسترسی غیرمجاز'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    setFlash('error', 'شما به این بخش دسترسی ندارید.');
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

function requireAdmin(): void {
    requireLogin();
    if (!isAdmin()) {
        denyRoleAccess();
    }
}

function requireOperator(): void {
    requireLogin();
    if (!isOperator()) {
        denyRoleAccess();
    }
}

function requireTechnician(): void {
    requireLogin();
    if (!isTechnician()) {
        denyRoleAccess();
    }
}

function requireAccountant(): void {
    requireLogin();
    if (!isAccountant()) {
        denyRoleAccess();
    }
}

/**
 * ورود کاربر
 */
function loginUser(array $user): void {
    $_SESSION['user_id'] = $user['user_id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['user'] = $user;
    session_regenerate_id(true);
    require_once __DIR__ . '/../controllers/audit_controller.php';
    logAudit('login', 'user', $user['user_id']);
}

/**
 * خروج
 */
function logoutUser(): void {
    $userId = isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

    // خروج از سیستم نباید به دیتابیس وابسته باشد؛ لاگ ممیزی فقط اگر PDO از قبل آماده باشد ثبت می‌شود.
    if ($userId && isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        try {
            require_once __DIR__ . '/../controllers/audit_controller.php';
            logAudit('logout', 'user', $userId);
        } catch (Throwable $e) {
            error_log('Logout audit error: ' . $e->getMessage());
        }
    }

    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }
}