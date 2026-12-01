<?php
declare(strict_types=1);

// raju-auth 의 모든 화면은 이 파일을 거친다. (.htaccess 가 없는 주소를 모두 여기로 보낸다.)

require __DIR__ . '/lib/bootstrap.php';

force_https();
security_headers();

if (!au_config()) redirect(au_base() . '/install/');

// 새 버전 파일을 올리고 설치 화면을 열지 않았으면, 구조를 먼저 맞추라고 알린다.
$files = migration_files(AU_ROOT . '/migrations');
$latest = $files ? (int)substr(basename(end($files)), 0, 3) : 0;
if (current_schema_version(db(), au_prefix()) < $latest) {
    http_response_code(503);
    render('업데이트 필요', hero_icon('database', 'warn') . '<h1>새 버전을 마무리해 주세요</h1><p class="sub">raju-auth 의 새 버전 파일이 올라왔습니다. 담당자가 <a href="' . h(au_base() . '/install/') . '">설치 화면</a>을 한 번 열면 데이터베이스가 새 버전으로 바뀝니다.</p>');
}

const ROUTES = [
    '/' => 'home.php',
    '/login' => 'login.php',
    '/logout' => 'logout.php',
    '/signup' => 'signup.php',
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
if ($page === null) {
    http_response_code(404);
    render('찾을 수 없음', hero_icon('search', 'warn') . '<h1>찾을 수 없는 주소입니다</h1><p><a class="btn" href="' . h(url('/')) . '">' . icon('house') . '첫 화면으로</a></p>');
}
require __DIR__ . '/pages/' . $page;
