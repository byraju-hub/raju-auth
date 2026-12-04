<?php
declare(strict_types=1);

// 요청과 응답 도우미.

/** raju-auth 가 설치된 폴더의 주소. 예: /auth (사이트 맨 위에 설치했다면 빈 문자열) */
function au_base(): string
{
    static $b = null;
    if ($b !== null) return $b;
    // Windows 의 PHP 는 맨 위 폴더의 dirname 이 백슬래시가 되므로 슬래시로 통일한다.
    $p = rtrim(str_replace(chr(92), '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'))), '/');
    return $b = ($p === '.' ? '' : $p);
}

/** raju-auth 안의 주소. url('/login', ['app' => 'fm']) → /auth/login?app=fm */
function url(string $path, array $query = []): string
{
    $q = array_filter($query, fn($v) => $v !== null && $v !== '');
    return au_base() . $path . ($q ? '?' . http_build_query($q) : '');
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

/** 이 요청의 경로 (설치 폴더를 뺀 것). 예: /admin/accounts */
function req_path(): string
{
    $p = rawurldecode((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH));
    $b = au_base();
    if ($b !== '' && str_starts_with($p, $b)) $p = substr($p, strlen($b));
    $p = '/' . trim($p, '/');
    return $p === '/index.php' ? '/' : $p;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** 화면 응답에 붙이는 보안 헤더. 같은 사이트 밖에서는 끼워 넣지 못하게 하고(같은 사이트의 관리 화면 틀 안에서는 열림), 이 폴더의 파일만 읽게 한다. */
function security_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: same-origin');
    // 웹폰트를 고른 경우에만 그 글꼴을 내려받는 주소를 더한다
    $fs = font_sources();
    $style = implode(' ', array_merge(["'self'"], $fs['style']));
    $font = $fs['font'] ? 'font-src ' . implode(' ', $fs['font']) . '; ' : '';
    $connect = stats_script() !== '' ? "connect-src 'self'; " : ''; // 방문 기록 스크립트를 켠 경우에만 같은 사이트로 보내게 한다
    header("Content-Security-Policy: default-src 'none'; style-src {$style}; {$font}{$connect}script-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'self'; base-uri 'none'");
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('Cache-Control: no-store');
    if (is_https()) header('Strict-Transport-Security: max-age=15552000');
}

/** http 로 들어오면 https 로 보낸다. (서버가 바꿔 주지 않으므로 직접. 내 컴퓨터에서 시험할 때는 그대로) */
function force_https(): void
{
    if (is_https()) return;
    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    if ($host === '' || preg_match('/^(localhost|127\.0\.0\.1|\[::1\])(:\d+)?$/i', $host)) return;
    header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}

function redirect(string $to, int $status = 303): never
{
    header('Location: ' . $to, true, $status);
    exit;
}

function h(mixed $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/** 접속한 곳의 IP. (호스팅 앞단이 바꿔 적는 머리글은 믿지 않는다.) */
function client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function user_agent(): string
{
    return mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
}

/** 보낸 값(POST)을 글자로. 앞뒤 빈칸은 지우고 길이를 자른다. */
function in_post(string $k, int $max = 200): string
{
    $v = $_POST[$k] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}

/** 주소의 값(GET)을 글자로. */
function in_get(string $k, int $max = 500): string
{
    $v = $_GET[$k] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}

/** 비밀번호처럼 앞뒤 빈칸도 그대로 받아야 하는 값 */
function in_raw(string $k, int $max = 200): string
{
    $v = $_POST[$k] ?? '';
    return is_string($v) ? substr($v, 0, $max) : '';
}

/**
 * raju-auth 안으로 돌아갈 주소만 허용한다(다른 사이트로 보내는 악용 방지). 맞지 않으면 null.
 * 예: /auth/login?app=fm&return=%2Ffm%2F
 */
function safe_local_next(string $next): ?string
{
    if ($next === '' || !RajuAuthClient::isSafePath($next)) return null;
    $b = au_base() . '/';
    return str_starts_with($next, $b) || $next === au_base() ? $next : null;
}
