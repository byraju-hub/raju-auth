<?php
require __DIR__ . '/_boot.php';

// 입장권을 받는 주소 (raju-auth 에 callback_path 로 등록)
$r = $ra->redeem((string)($_GET['t'] ?? ''));
if (!$r['ok']) out(401, $r);
session_regenerate_id(true);
$_SESSION['raju_auth'] = $r['state'];
header('Location: ' . $ra->safeReturn((string)($_GET['r'] ?? '')), true, 303);
