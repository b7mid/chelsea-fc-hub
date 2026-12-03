<?php
declare(strict_types=1);
require_once __DIR__ . '/../security.php';
sendSecurityHeaders('application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

require_once __DIR__ . '/../sync_engine.php';
$force = isset($_GET['force']) && $_GET['force'] === '1';
echo json_encode(getChelseaState($force), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
