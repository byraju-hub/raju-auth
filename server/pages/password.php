<?php
declare(strict_types=1);

// 비밀번호 변경. 임시 비밀번호로 로그인한 경우 여기서 새 비밀번호를 정해야 다른 화면으로 갈 수 있다.
// 바꾸면 지금 쓰는 기기만 남기고 모든 로그인이 끝난다(모든 프로그램 포함).

$me = require_login();
$forced = (int)$me['must_change_password'] === 1;
if (is_demo($me)) render('비밀번호 변경', hero_icon('ban', 'warn') . '<h1>비밀번호 변경</h1>' . notice('warn', '체험 계정은 비밀번호를 바꿀 수 없습니다.') . '<p><a class="btn" href="' . h(url('/')) . '">첫 화면으로</a></p>');

$app = app_by_code(in_get('app', 20));
$nextIn = safe_local_next(in_get('next', 2000));
$self = url('/password', ['app' => $app['code'] ?? null, 'return' => $app ? app_return($app, in_get('return', 2000)) : null, 'next' => $nextIn]);
$after = $app ? url('/login', ['app' => $app['code'], 'return' => app_return($app, in_get('return', 2000))])
    : ($nextIn ?? url('/', ['m' => 'password_changed']));

$error = '';
if (is_post()) {
    $pw = in_raw('password');
    if (!csrf_ok()) $error = CSRF_MESSAGE;
    elseif (!$forced && throttled('reauth', $me['login_id'])) $error = '여러 번 틀렸습니다. 15분 뒤에 다시 시도해 주세요.';
    elseif (!$forced && !check_password($me, in_raw('current'))) {
        record_attempt('reauth', $me['login_id']);
        $error = '지금 비밀번호가 맞지 않습니다.';
    } elseif ($e = valid_password($pw, in_raw('password2'), $me['login_id'])) $error = $e;
    elseif (password_verify($pw, (string)$me['password_hash'])) $error = '지금과 다른 비밀번호로 정해 주세요.';
    else {
        set_password((int)$me['id'], $pw, false, (int)$me['session_id']);
        mark_reauth((int)$me['session_id']);
        audit('password_change', (int)$me['id'], $forced ? '임시 비밀번호 변경' : '');
        redirect($after);
    }
}

$min = (int)setting('password_min');
render('비밀번호 변경', hero_icon('key-round') . '<h1>비밀번호 변경</h1>'
    . ($forced ? notice('warn', '임시 비밀번호로 로그인했습니다. 계속하려면 새 비밀번호를 정해 주세요.') : '<p class="sub">바꾸면 이 기기를 뺀 다른 기기의 로그인이 모두 끝납니다.</p>')
    . ($error !== '' ? notice('err', h($error)) : '')
    . '<form method="post" action="' . h($self) . '">' . csrf_field()
    . '<input type="text" name="username" value="' . h($me['login_id']) . '" autocomplete="username" hidden>'
    . ($forced ? '' : field('지금 비밀번호', 'current', '', 'password', ['autocomplete' => 'current-password', 'required' => true]))
    . field('새 비밀번호', 'password', '', 'password', ['autocomplete' => 'new-password', 'required' => true, 'minlength' => $min], "{$min}자 이상")
    . field('새 비밀번호 확인', 'password2', '', 'password', ['autocomplete' => 'new-password', 'required' => true, 'minlength' => $min])
    . '<div class="actions"><button class="btn primary" type="submit">' . icon('check') . '바꾸기</button>' . ($forced ? '' : '<a class="btn" href="' . h(url('/me')) . '">취소</a>') . '</div></form>');
