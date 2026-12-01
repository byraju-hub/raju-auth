<?php
require __DIR__ . '/_boot.php';

// 요청마다 확인. 화면 프로그램이면 $r['url'] 로 보내고, API 라면 401 과 주소를 돌려준다.
$level = (int)($_GET['level'] ?? 0);
$r = $ra->check($_SESSION['raju_auth'] ?? null, $level);
if (!$r['ok']) {
    if (in_array($r['reason'], ['login', 'forbidden'], true)) unset($_SESSION['raju_auth']);
    out(401, $r);
}
out(200, ['ok' => true, 'app' => $cfg['app'], 'account' => $r['account']]);
