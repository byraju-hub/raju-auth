<?php
declare(strict_types=1);

// raju-auth 의 모든 화면은 이 파일을 거친다. (.htaccess 가 없는 주소를 모두 여기로 보낸다.)

require __DIR__ . '/lib/bootstrap.php';

force_https();
security_headers();

if (!au_config()) redirect(au_base() . '/install/');

// 새 버전 파일을 올렸는데 구조가 아직 옛것이면, 최고관리자가 /update 에서 적용하기 전까지 로그인과 /update 만 연다.
$files = migration_files(AU_ROOT . '/migrations');
$latest = $files ? (int)substr(basename(end($files)), 0, 3) : 0;
$state = au_state(db(), au_prefix());
$outdated = $state['schema'] < $latest;
if (!$outdated && ($state['version'] !== AU_VERSION || $state['contract'] !== RajuAuthClient::CONTRACT)) {
    // 구조 변경이 없는 새 버전: 기록된 버전만 맞춘다 (파일에서 정해지는 값이라 누가 열어도 같다)
    try {
        au_write_meta(db(), au_prefix());
    } catch (Throwable $e) {
        au_log('warn', 'meta sync: ' . $e->getMessage());
    }
}

const ROUTES = [
    '/' => 'home.php',
    '/login' => 'login.php',
    '/logout' => 'logout.php',
    '/signup' => 'signup.php',
    '/update' => 'update.php',
    '/me' => 'me.php',
    '/password' => 'password.php',
    '/forgot' => 'forgot.php',
    '/reset' => 'reset.php',
    '/verify-email' => 'verify_email.php',
    '/invite' => 'invite.php',
    '/admin' => 'admin_accounts.php',
    '/admin/accounts' => 'admin_accounts.php',
    '/admin/account' => 'admin_account.php',
    '/admin/apps' => 'admin_apps.php',
    '/admin/settings' => 'admin_settings.php',
    '/admin/log' => 'admin_log.php',
];

$page = ROUTES[req_path()] ?? null;
if ($outdated && !in_array($page, ['login.php', 'logout.php', 'update.php'], true)) {
    http_response_code(503);
    render('업데이트 필요', hero_icon('database', 'warn') . '<h1>새 버전을 마무리해 주세요</h1><p class="sub">raju-auth 의 새 버전 파일이 올라왔습니다. 최고관리자가 <a href="' . h(url('/update')) . '">새 버전 마무리</a>에서 로그인해 적용하면 다시 쓸 수 있습니다.</p>');
}
if ($page === null) {
    http_response_code(404);
    render('찾을 수 없음', hero_icon('search', 'warn') . '<h1>찾을 수 없는 주소입니다</h1><p><a class="btn" href="' . h(url('/')) . '">' . icon('house') . '첫 화면으로</a></p>');
}
require __DIR__ . '/pages/' . $page;
