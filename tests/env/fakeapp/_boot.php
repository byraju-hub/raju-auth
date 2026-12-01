<?php
// 시험용 가짜 프로그램. raju-auth-client.php 를 쓰는 방법을 그대로 따라 한다. 배포하지 않는다.
declare(strict_types=1);

$cfg = require __DIR__ . '/config.php';           // ['app' => 'demo', 'db' => [...], 'prefix' => 'au_']
require dirname(__DIR__) . '/auth/client/raju-auth-client.php';

$d = $cfg['db'];
$pdo = new PDO("mysql:host={$d['host']};port={$d['port']};dbname={$d['name']};charset=utf8mb4", $d['user'], $d['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("SET time_zone = '+09:00'");
$ra = new RajuAuthClient($pdo, ['app' => $cfg['app'], 'prefix' => $cfg['prefix'], 'auth_url' => '/auth']);

$base = '/' . basename(__DIR__);
session_name('sid_' . $cfg['app']);
session_set_cookie_params(['path' => $base . '/', 'httponly' => true, 'samesite' => 'Lax']);
session_start();

function out(int $status, array $data): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
