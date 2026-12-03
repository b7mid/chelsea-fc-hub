<?php
declare(strict_types=1);
require_once __DIR__ . '/../security.php';
sendSecurityHeaders('application/json; charset=utf-8');

echo json_encode([
    'status' => 'ok',
    'service' => 'chelsea-fc-command-hub',
    'php' => PHP_VERSION,
    'csrf_ready' => true,
    'license' => 'MIT',
    'timestamp' => gmdate('c')
]);
