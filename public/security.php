<?php
declare(strict_types=1);

function initSecureSession(): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return;
    }

    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
        (($_SERVER['SERVER_PORT'] ?? '') === '443') ||
        (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https')
    );

    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    if ($isHttps) {
        ini_set('session.cookie_secure', '1');
    }

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

function getCsrfToken(): string {
    initSecureSession();
    return (string)$_SESSION['csrf_token'];
}

function verifyCsrfToken(?string $token): bool {
    initSecureSession();
    $expected = (string)($_SESSION['csrf_token'] ?? '');
    if ($expected === '' || !is_string($token) || $token === '') {
        return false;
    }
    return hash_equals($expected, $token);
}

function sendSecurityHeaders(string $contentType = 'text/html; charset=utf-8'): void {
    $isHttps = (
        (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
        (($_SERVER['SERVER_PORT'] ?? '') === '443') ||
        (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https')
    );

    header('Content-Type: ' . $contentType);
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    if ($isHttps) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

function buildOutboundStreamContext(string $acceptHeader, int $timeout = 5) {
    $ssl = [
        'verify_peer'      => true,
        'verify_peer_name' => true,
        'allow_self_signed' => false,
    ];
    $caFile = getenv('SSL_CA_FILE') ?: '';
    if ($caFile !== '' && is_file($caFile)) {
        $ssl['cafile'] = $caFile;
    }

    return stream_context_create([
        'http' => [
            'timeout'        => $timeout,
            'ignore_errors'  => true,
            'protocol_version' => 1.1,
            'header'         => "User-Agent: ChelseaCommandHub/6.0\r\nAccept: {$acceptHeader}\r\nConnection: close\r\n"
        ],
        'ssl' => $ssl
    ]);
}
