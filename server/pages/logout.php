<?php
declare(strict_types=1);

// 로그아웃. 여기서 세션을 끝내면 모든 프로그램이 다음 요청 때 로그아웃된다.
// 프로그램은 자기 세션을 지운 뒤 /logout?app=fm 으로 보낸다. 다른 사이트가 몰래 로그아웃시키지 못하도록
// 주소만 열면(GET) 확인 양식을 보여 주고(화면이 스스로 제출), 양식(POST)으로만 로그아웃한다.

$app = app_by_code(in_get('app', 20));
$next = safe_local_next(in_get('next', 2000));
$after = $next ?? url('/login', ['app' => $app['code'] ?? null, 'm' => 'logged_out']);

if (is_post() && csrf_ok()) {
    if (current_session()) {
        audit('logout', (int)current_session()['id'], '', $app['code'] ?? null);
        end_current_session();
    }
    redirect($after);
}

if (!current_session()) redirect($after);

// 같은 사이트의 프로그램에서 넘어온 경우만 화면이 스스로 제출한다. 다른 사이트의 링크로 왔으면 버튼을 눌러야 한다.
$fromHere = ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'same-origin'
    || (($_SERVER['HTTP_REFERER'] ?? '') !== '' && !foreign_origin());

render('로그아웃', hero_icon('log-out') . '<h1>로그아웃</h1><p class="sub">모든 프로그램에서 로그아웃합니다.</p>'
    . '<form method="post" action="' . h(url('/logout', ['app' => $app['code'] ?? null, 'next' => $next])) . '"' . ($fromHere ? ' data-autosubmit' : '') . '>' . csrf_field()
    . '<div class="actions"><button class="btn primary" type="submit">' . icon('log-out') . '로그아웃</button><a class="btn" href="' . h(url('/')) . '">취소</a></div></form>');
