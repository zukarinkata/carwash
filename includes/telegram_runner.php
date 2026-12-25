<?php
require_once __DIR__ . '/telegram.php';

function tgRunnerStatusFile(): string {
    return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'carwash_telegram_worker_status.json';
}

function tgRunnerLockFile(): string {
    return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'carwash_telegram_worker.lock';
}

function tgRunnerIsWindows(): bool {
    return strtoupper(substr(PHP_OS_FAMILY, 0, 3)) === 'WIN';
}

function tgRunnerCanStartProcess(): bool {
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    return function_exists('popen') && !in_array('popen', $disabled, true);
}

function tgRunnerPhpBinary(): ?string {
    $candidates = [];

    $settingPath = trim((string)tgSetting('telegram_php_cli_path', ''));
    if ($settingPath !== '') $candidates[] = $settingPath;

    $envPath = trim((string)getenv('CARWASH_PHP_CLI'));
    if ($envPath !== '') $candidates[] = $envPath;

    if (defined('PHP_BINARY') && PHP_BINARY) {
        $binaryName = strtolower(basename((string)PHP_BINARY));
        if (PHP_SAPI === 'cli' || str_contains($binaryName, 'php')) {
            $candidates[] = PHP_BINARY;
        }
    }

    if (tgRunnerIsWindows()) {
        $candidates[] = 'C:\\xampp\\php\\php.exe';
        $candidates[] = 'C:\\wamp64\\bin\\php\\php.exe';
        $candidates[] = 'php.exe';
    } else {
        $candidates[] = '/data/data/ru.ksweb/files/php/bin/php';
        $candidates[] = '/data/data/com.termux/files/usr/bin/php';
        $candidates[] = '/usr/bin/php';
        $candidates[] = '/usr/local/bin/php';
        $candidates[] = 'php';
    }

    foreach (array_unique($candidates) as $candidate) {
        if ($candidate === '') continue;
        if (str_contains($candidate, DIRECTORY_SEPARATOR) || preg_match('/^[A-Za-z]:\\\\/', $candidate)) {
            if (is_file($candidate)) return $candidate;
            continue;
        }
        return $candidate;
    }

    return null;
}

function tgRunnerStatus(): array {
    $statusFile = tgRunnerStatusFile();
    $status = [
        'running' => false,
        'supported' => tgRunnerCanStartProcess(),
        'updated_at' => null,
        'age_seconds' => null,
        'pid' => null,
        'php_binary' => tgRunnerPhpBinary(),
        'status_file' => $statusFile,
    ];

    if (!is_file($statusFile)) {
        return $status;
    }

    $raw = @file_get_contents($statusFile);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($data)) {
        return $status;
    }

    $updatedAt = (int)($data['updated_at'] ?? 0);
    $age = $updatedAt > 0 ? time() - $updatedAt : null;
    $status['updated_at'] = $updatedAt > 0 ? date('Y-m-d H:i:s', $updatedAt) : null;
    $status['age_seconds'] = $age;
    $status['pid'] = $data['pid'] ?? null;
    $status['last_message'] = $data['message'] ?? null;
    $status['last_error'] = $data['error'] ?? null;
    $status['running'] = $age !== null && $age <= 90;
    return $status;
}

function tgRunnerQuote(string $value): string {
    if (tgRunnerIsWindows()) {
        return '"' . str_replace('"', '""', $value) . '"';
    }
    return escapeshellarg($value);
}

function tgRunnerStart(): array {
    $status = tgRunnerStatus();
    if ($status['running']) {
        return ['ok' => true, 'started' => false, 'status' => $status];
    }

    if (!tgRunnerCanStartProcess()) {
        return ['ok' => false, 'started' => false, 'msg' => 'تابع popen در PHP غیرفعال است.', 'status' => $status];
    }

    $php = tgRunnerPhpBinary();
    if (!$php) {
        return ['ok' => false, 'started' => false, 'msg' => 'مسیر PHP CLI پیدا نشد.', 'status' => $status];
    }

    $script = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR . 'telegram_worker.php';
    if (!is_file($script)) {
        return ['ok' => false, 'started' => false, 'msg' => 'فایل worker پیدا نشد.', 'status' => $status];
    }

    if (tgRunnerIsWindows()) {
        $cmd = 'cmd /C start "" /B ' . tgRunnerQuote($php) . ' ' . tgRunnerQuote($script) . ' >NUL 2>&1';
    } else {
        $cmd = 'nohup ' . tgRunnerQuote($php) . ' ' . tgRunnerQuote($script) . ' >/dev/null 2>&1 &';
    }

    $handle = @popen($cmd, 'r');
    if (!$handle) {
        return ['ok' => false, 'started' => false, 'msg' => 'اجرای process پس‌زمینه ناموفق بود.', 'status' => $status];
    }
    @pclose($handle);

    clearstatcache(true, tgRunnerStatusFile());
    usleep(250000);

    return ['ok' => true, 'started' => true, 'status' => tgRunnerStatus()];
}
