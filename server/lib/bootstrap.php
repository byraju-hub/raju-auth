<?php
declare(strict_types=1);

// raju-auth 공통 시작 파일. 모든 화면 요청이 index.php 를 거쳐 여기로 온다.

const AU_VERSION = '0.7.0';
define('AU_ROOT', dirname(__DIR__));   // 설치 폴더 (예: 사이트의 /auth)
define('AU_DATA', AU_ROOT . '/data');  // 설정·로그. 웹에서 직접 열리지 않는다.

date_default_timezone_set('Asia/Seoul');
mb_internal_encoding('UTF-8');
ini_set('display_errors', '0');

// 앞단 프록시(Cloudflare Worker)를 거친 접속이면 방문자 IP·주소를 바로잡는다. 사이트에 이 파일이 있을 때만.
if (is_file($proxyFix = ($_SERVER['DOCUMENT_ROOT'] ?? '') . '/_priv/clientip.php')) require_once $proxyFix;

require AU_ROOT . '/client/raju-auth-client.php'; // 연결 규칙(사용 허가·보안 수준 판단)은 연결 파일 한 곳에만 둔다
require __DIR__ . '/http.php';
require __DIR__ . '/db.php';
require __DIR__ . '/settings.php';
require __DIR__ . '/csrf.php';
require __DIR__ . '/throttle.php';
require __DIR__ . '/audit.php';
require __DIR__ . '/accounts.php';
require __DIR__ . '/session.php';
require __DIR__ . '/apps.php';
require __DIR__ . '/mail.php';
require __DIR__ . '/cmlink.php';
require __DIR__ . '/view.php';

/** 설치 때 만들어지는 설정(DB 접속 정보, 표 앞글자, 비밀 키). 설치 전이면 null. */
function au_config(): ?array
{
    static $c = false;
    if ($c === false) {
        $f = AU_DATA . '/config.php';
        $c = is_file($f) ? require $f : null;
    }
    return $c;
}

function au_log(string $level, string $message): void
{
    $line = date('Y-m-d H:i:s') . " [$level] " . str_replace(["\r", "\n"], ' ', $message) . "\n";
    $f = AU_DATA . '/app.log';
    // 기록이 계속 커지지 않게, 1MB 가 넘으면 이전 기록 하나만 남기고 새로 시작한다
    if (@filesize($f) > 1048576) @rename($f, $f . '.1');
    @file_put_contents(AU_DATA . '/app.log', $line, FILE_APPEND | LOCK_EX);
}

// 처리하지 못한 오류는 내용을 숨기고 기록만 남긴다.
set_exception_handler(function (Throwable $e): void {
    au_log('error', $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
    if (!headers_sent()) {
        http_response_code(500);
        render('문제가 생겼습니다', '<h1>문제가 생겼습니다</h1><p class="sub">잠시 뒤 다시 시도해 주세요. 계속되면 담당자에게 알려 주세요.</p>');
    }
});
