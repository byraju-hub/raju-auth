<?php
// 시험용 라우터 (PHP 내장 서버). 운영의 .htaccess 역할을 흉내 낸다. 배포하지 않는다.
//   php -S 127.0.0.1:8095 -t tests/env/www tests/env/router.php
$u = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$root = __DIR__ . '/www';
if (preg_match('#^/auth/(lib|pages|data|migrations|client)(/|$)#', $u)) {
    http_response_code(403);
    echo 'forbidden';
    return true;
}
if (str_starts_with($u, '/auth/') || $u === '/auth') {
    $file = $root . $u;
    if ($u !== '/auth/' && is_file($file)) return false;              // 그림·CSS·설치 화면
    if (is_dir($file) && is_file($file . '/index.php') && $u !== '/auth/') return false;
    $_SERVER['SCRIPT_NAME'] = '/auth/index.php';
    $_SERVER['SCRIPT_FILENAME'] = $root . '/auth/index.php';
    chdir($root . '/auth');
    require $root . '/auth/index.php';
    return true;
}
return false;
