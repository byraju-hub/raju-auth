<?php
declare(strict_types=1);

// 다른 사이트가 몰래 보낸 요청(CSRF) 막기.
// 브라우저에는 무작위 값 쿠키(au_csrf)를 두고, 화면의 양식에는 그 값을 비밀 키로 서명한 값을 넣는다.
// 보낸 양식의 값이 쿠키의 서명과 같고, 보낸 곳(Origin)이 이 사이트일 때만 받아들인다.

const AU_CSRF_COOKIE = 'au_csrf';

function cookie_opts(int $expires = 0): array
{
    return [
        'expires' => $expires,
        'path' => au_base() === '' ? '/' : au_base() . '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ];
}

function csrf_cookie(): string
{
    static $c = null;
    if ($c !== null) return $c;
    $c = (string)($_COOKIE[AU_CSRF_COOKIE] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $c)) {
        $c = bin2hex(random_bytes(32));
        setcookie(AU_CSRF_COOKIE, $c, cookie_opts(0));
        $_COOKIE[AU_CSRF_COOKIE] = $c;
    }
    return $c;
}

function csrf_token(): string
{
    return hash_hmac('sha256', 'csrf|' . csrf_cookie(), (string)au_config()['secret']);
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

/** 다른 사이트에서 보낸 요청인가 (Origin 이나 Referer 의 주소가 이 사이트와 다를 때) */
function foreign_origin(): bool
{
    $src = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($src === '' || $src === 'null') $src = (string)($_SERVER['HTTP_REFERER'] ?? '');
    if ($src === '') return false; // 보내지 않는 브라우저도 있다. 서명 확인으로 막는다.
    $host = strtolower((string)parse_url($src, PHP_URL_HOST));
    $port = parse_url($src, PHP_URL_PORT);
    $here = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    return ($port ? "$host:$port" : $host) !== $here;
}

/** POST 요청이 이 사이트의 화면에서 보낸 것인지 확인한다. 아니면 false. */
function csrf_ok(): bool
{
    if (!is_post() || foreign_origin()) return false;
    $sent = $_POST['csrf'] ?? '';
    return is_string($sent) && isset($_COOKIE[AU_CSRF_COOKIE]) && hash_equals(csrf_token(), $sent);
}

const CSRF_MESSAGE = '화면이 오래되었습니다. 새로고침한 뒤 다시 시도해 주세요.';
