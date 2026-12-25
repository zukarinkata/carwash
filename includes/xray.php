<?php
require_once __DIR__ . '/telegram.php';

function xraySetting(string $key, ?string $default = null): ?string {
    if (isset($GLOBALS['xray_setting_overrides']) && array_key_exists($key, $GLOBALS['xray_setting_overrides'])) {
        return $GLOBALS['xray_setting_overrides'][$key];
    }
    return tgSetting($key, $default);
}

function xraySetSettingOverrides(array $values): void {
    $GLOBALS['xray_setting_overrides'] = $values;
}

function xraySaveSetting(string $key, string $value): bool {
    return tgSaveSetting($key, $value);
}

function xrayIsWindows(): bool {
    return strtoupper(substr(PHP_OS_FAMILY, 0, 3)) === 'WIN';
}

function xrayCanStartProcess(): bool {
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    return function_exists('popen') && !in_array('popen', $disabled, true);
}

function xraySocksHost(): string {
    $host = trim((string)xraySetting('xray_socks_host', '127.0.0.1'));
    return $host !== '' ? $host : '127.0.0.1';
}

function xraySocksPort(): int {
    $port = (int)xraySetting('xray_socks_port', '10808');
    return ($port >= 1 && $port <= 65535) ? $port : 10808;
}

function xrayHttpPort(): int {
    $port = (int)xraySetting('xray_http_port', '10809');
    return ($port >= 1 && $port <= 65535) ? $port : 10809;
}

function xrayProxyUrl(): string {
    return 'socks5://' . xraySocksHost() . ':' . xraySocksPort();
}

function xrayIsEnabled(): bool {
    return xraySetting('xray_enabled', '0') === '1';
}

function xrayRuntimeDir(): string {
    $dir = trim((string)xraySetting('xray_runtime_dir', ''));
    if ($dir !== '') return rtrim($dir, DIRECTORY_SEPARATOR);
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'runtime' . DIRECTORY_SEPARATOR . 'xray';
}

function xrayRuntimeConfigPath(): string {
    return xrayRuntimeDir() . DIRECTORY_SEPARATOR . 'config.json';
}

function xrayStatusFile(): string {
    return xrayRuntimeDir() . DIRECTORY_SEPARATOR . 'status.json';
}

function xrayEnsureRuntimeDir(): bool {
    $dir = xrayRuntimeDir();
    return is_dir($dir) || @mkdir($dir, 0775, true);
}

function xrayBinaryPath(): ?string {
    $candidates = [];
    $settingPath = trim((string)xraySetting('xray_binary_path', ''));
    if ($settingPath !== '') $candidates[] = $settingPath;

    $envPath = trim((string)getenv('CARWASH_XRAY_BINARY'));
    if ($envPath !== '') $candidates[] = $envPath;

    if (xrayIsWindows()) {
        $candidates[] = 'C:\\xray\\xray.exe';
        $candidates[] = 'C:\\Program Files\\Xray\\xray.exe';
        $candidates[] = 'xray.exe';
    } else {
        $candidates[] = '/data/data/com.termux/files/usr/bin/xray';
        $candidates[] = '/usr/bin/xray';
        $candidates[] = '/usr/local/bin/xray';
        $candidates[] = 'xray';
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

function xrayPortStatus(float $timeout = 0.5): array {
    $host = xraySocksHost();
    $port = xraySocksPort();
    $errno = 0;
    $errstr = '';
    $fp = @fsockopen($host, $port, $errno, $errstr, $timeout);
    if (is_resource($fp)) {
        fclose($fp);
        return ['open' => true, 'host' => $host, 'port' => $port, 'error' => null];
    }
    return ['open' => false, 'host' => $host, 'port' => $port, 'error' => $errstr ?: ('errno ' . $errno)];
}

function xrayPlatformHint(): string {
    return xrayIsWindows() ? 'xampp' : 'ksweb';
}

function xrayB64Decode(string $value): ?string {
    $value = strtr(trim($value), '-_', '+/');
    $pad = strlen($value) % 4;
    if ($pad > 0) $value .= str_repeat('=', 4 - $pad);
    $decoded = base64_decode($value, true);
    return $decoded === false ? null : $decoded;
}

function xrayParseQuery(string $query): array {
    $params = [];
    parse_str($query, $params);
    return array_map(static fn($v) => is_string($v) ? rawurldecode($v) : $v, $params);
}

function xrayBuildStreamSettings(array $params): array {
    $network = (string)($params['type'] ?? $params['net'] ?? 'tcp');
    if ($network === '') $network = 'tcp';

    $security = (string)($params['security'] ?? $params['tls'] ?? '');
    if ($security === '1') $security = 'tls';
    if ($security === '') $security = 'none';

    $stream = ['network' => $network, 'security' => $security];
    $sni = (string)($params['sni'] ?? $params['serverName'] ?? '');
    $alpn = (string)($params['alpn'] ?? '');

    if ($security === 'tls') {
        $tls = [];
        if ($sni !== '') $tls['serverName'] = $sni;
        if ($alpn !== '') $tls['alpn'] = array_values(array_filter(explode(',', $alpn)));
        $stream['tlsSettings'] = $tls;
    } elseif ($security === 'reality') {
        $reality = [];
        if ($sni !== '') $reality['serverName'] = $sni;
        foreach (['fp' => 'fingerprint', 'pbk' => 'publicKey', 'sid' => 'shortId', 'spx' => 'spiderX'] as $from => $to) {
            if (!empty($params[$from])) $reality[$to] = (string)$params[$from];
        }
        $stream['realitySettings'] = $reality;
    }

    if ($network === 'ws') {
        $ws = [];
        if (!empty($params['path'])) $ws['path'] = (string)$params['path'];
        if (!empty($params['host'])) $ws['headers'] = ['Host' => (string)$params['host']];
        $stream['wsSettings'] = $ws;
    } elseif ($network === 'grpc') {
        $stream['grpcSettings'] = ['serviceName' => (string)($params['serviceName'] ?? $params['path'] ?? '')];
    } elseif ($network === 'tcp' && !empty($params['headerType']) && $params['headerType'] !== 'none') {
        $stream['tcpSettings'] = ['header' => ['type' => (string)$params['headerType']]];
    }

    return $stream;
}

function xrayParseVless(string $uri): array {
    $parts = parse_url($uri);
    if (!$parts || empty($parts['user']) || empty($parts['host'])) {
        throw new InvalidArgumentException('لینک VLESS نامعتبر است.');
    }
    $params = xrayParseQuery($parts['query'] ?? '');
    $user = ['id' => rawurldecode($parts['user']), 'encryption' => (string)($params['encryption'] ?? 'none')];
    if (!empty($params['flow'])) $user['flow'] = (string)$params['flow'];
    return [
        'protocol' => 'vless',
        'settings' => ['vnext' => [[
            'address' => $parts['host'],
            'port' => (int)($parts['port'] ?? 443),
            'users' => [$user],
        ]]],
        'streamSettings' => xrayBuildStreamSettings($params),
    ];
}

function xrayParseTrojan(string $uri): array {
    $parts = parse_url($uri);
    if (!$parts || empty($parts['user']) || empty($parts['host'])) {
        throw new InvalidArgumentException('لینک Trojan نامعتبر است.');
    }
    $params = xrayParseQuery($parts['query'] ?? '');
    if (empty($params['security'])) $params['security'] = 'tls';
    return [
        'protocol' => 'trojan',
        'settings' => ['servers' => [[
            'address' => $parts['host'],
            'port' => (int)($parts['port'] ?? 443),
            'password' => rawurldecode($parts['user']),
        ]]],
        'streamSettings' => xrayBuildStreamSettings($params),
    ];
}

function xrayParseVmess(string $uri): array {
    $payload = substr($uri, strlen('vmess://'));
    $decoded = xrayB64Decode($payload);
    $json = is_string($decoded) ? json_decode($decoded, true) : null;
    if (!is_array($json) || empty($json['add']) || empty($json['id'])) {
        throw new InvalidArgumentException('لینک VMess نامعتبر است.');
    }
    $params = [
        'net' => (string)($json['net'] ?? 'tcp'),
        'type' => (string)($json['net'] ?? 'tcp'),
        'security' => !empty($json['tls']) ? (string)$json['tls'] : 'none',
        'sni' => (string)($json['sni'] ?? $json['host'] ?? ''),
        'host' => (string)($json['host'] ?? ''),
        'path' => (string)($json['path'] ?? ''),
        'alpn' => is_array($json['alpn'] ?? null) ? implode(',', $json['alpn']) : (string)($json['alpn'] ?? ''),
    ];
    return [
        'protocol' => 'vmess',
        'settings' => ['vnext' => [[
            'address' => (string)$json['add'],
            'port' => (int)($json['port'] ?? 443),
            'users' => [[
                'id' => (string)$json['id'],
                'alterId' => (int)($json['aid'] ?? 0),
                'security' => (string)($json['scy'] ?? 'auto'),
            ]],
        ]]],
        'streamSettings' => xrayBuildStreamSettings($params),
    ];
}

function xrayParseConfigUri(string $uri): array {
    $uri = trim($uri);
    if (str_starts_with($uri, 'vless://')) return xrayParseVless($uri);
    if (str_starts_with($uri, 'vmess://')) return xrayParseVmess($uri);
    if (str_starts_with($uri, 'trojan://')) return xrayParseTrojan($uri);
    throw new InvalidArgumentException('فقط لینک‌های vless://، vmess:// و trojan:// پشتیبانی می‌شوند.');
}

function xrayBuildRuntimeConfig(string $uri): array {
    $outbound = xrayParseConfigUri($uri);
    return [
        'log' => ['loglevel' => 'warning'],
        'inbounds' => [[
            'tag' => 'carwash-socks',
            'listen' => xraySocksHost(),
            'port' => xraySocksPort(),
            'protocol' => 'socks',
            'settings' => ['auth' => 'noauth', 'udp' => true],
        ], [
            'tag' => 'carwash-http',
            'listen' => xraySocksHost(),
            'port' => xrayHttpPort(),
            'protocol' => 'http',
            'settings' => [],
        ]],
        'outbounds' => [$outbound],
    ];
}

function xrayGenerateRuntimeConfig(?string $uri = null): array {
    $uri = trim((string)($uri ?? xraySetting('xray_config_uri', '')));
    if ($uri === '') {
        return ['ok' => false, 'msg' => 'لینک کانفیگ Xray/V2Ray وارد نشده است.'];
    }
    if (!xrayEnsureRuntimeDir()) {
        return ['ok' => false, 'msg' => 'ساخت پوشه runtime برای Xray ناموفق بود.'];
    }
    try {
        $config = xrayBuildRuntimeConfig($uri);
        $json = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($json) || @file_put_contents(xrayRuntimeConfigPath(), $json) === false) {
            return ['ok' => false, 'msg' => 'نوشتن فایل config Xray ناموفق بود.'];
        }
        return ['ok' => true, 'path' => xrayRuntimeConfigPath(), 'protocol' => $config['outbounds'][0]['protocol'] ?? 'unknown'];
    } catch (Throwable $e) {
        return ['ok' => false, 'msg' => $e->getMessage()];
    }
}

function xrayQuote(string $value): string {
    if (xrayIsWindows()) {
        return '"' . str_replace('"', '""', $value) . '"';
    }
    return escapeshellarg($value);
}

function xrayReadStatus(): array {
    $port = xrayPortStatus();
    $status = [
        'running' => $port['open'],
        'port_open' => $port['open'],
        'host' => $port['host'],
        'port' => $port['port'],
        'binary' => xrayBinaryPath(),
        'config_path' => xrayRuntimeConfigPath(),
        'status_file' => xrayStatusFile(),
        'supported' => xrayCanStartProcess(),
    ];
    if (is_file(xrayStatusFile())) {
        $raw = @file_get_contents(xrayStatusFile());
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($data)) $status = array_merge($status, $data);
    }
    return $status;
}

function xrayWriteStatus(array $data): void {
    if (!xrayEnsureRuntimeDir()) return;
    $data['updated_at'] = time();
    @file_put_contents(xrayStatusFile(), json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function xrayStart(): array {
    $current = xrayPortStatus(0.2);
    if ($current['open']) {
        return ['ok' => true, 'started' => false, 'msg' => 'پورت SOCKS از قبل باز است؛ Xray احتمالا در حال اجراست.', 'status' => xrayReadStatus()];
    }
    if (!xrayCanStartProcess()) {
        return ['ok' => false, 'started' => false, 'msg' => 'تابع popen در PHP غیرفعال است.', 'status' => xrayReadStatus()];
    }
    $generated = xrayGenerateRuntimeConfig();
    if (!($generated['ok'] ?? false)) {
        return ['ok' => false, 'started' => false, 'msg' => $generated['msg'] ?? 'تولید config ناموفق بود.', 'status' => xrayReadStatus()];
    }
    $binary = xrayBinaryPath();
    if (!$binary) {
        return ['ok' => false, 'started' => false, 'msg' => 'مسیر فایل اجرایی Xray پیدا نشد.', 'status' => xrayReadStatus()];
    }

    $configPath = xrayRuntimeConfigPath();
    if (xrayIsWindows()) {
        $cmd = 'cmd /C start "" /B ' . xrayQuote($binary) . ' run -config ' . xrayQuote($configPath) . ' >NUL 2>&1';
    } else {
        $cmd = 'nohup ' . xrayQuote($binary) . ' run -config ' . xrayQuote($configPath) . ' >/dev/null 2>&1 &';
    }

    $handle = @popen($cmd, 'r');
    if (!$handle) {
        return ['ok' => false, 'started' => false, 'msg' => 'اجرای Xray ناموفق بود.', 'status' => xrayReadStatus()];
    }
    @pclose($handle);
    usleep(350000);
    $status = xrayReadStatus();
    xrayWriteStatus([
        'last_command' => $cmd,
        'last_config_path' => $configPath,
        'last_binary' => $binary,
        'last_start_at' => date('Y-m-d H:i:s'),
        'last_message' => $status['running'] ? 'Xray started and SOCKS port is open.' : 'Xray command was issued; SOCKS port is not open yet.',
    ]);
    return ['ok' => true, 'started' => true, 'msg' => 'دستور اجرای Xray ارسال شد.', 'status' => xrayReadStatus()];
}
