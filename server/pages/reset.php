<?php
declare(strict_types=1);

// 메일의 재설정 링크. 새 비밀번호를 정하면 모든 기기에서 로그아웃된다.
// 업무 권한이 있는 계정이면 기록에 남겨 담당자가 볼 수 있게 한다.

$tokIn = in_get('t', 100);
$tok = mail_enabled() ? find_email_token($tokIn, 'reset') : null;
$acc = $tok ? account_by_id((int)$tok['account_id']) : null;
if (!$tok || !$acc || $acc['status'] !== 'active' || $acc['verified_email'] !== $tok['email']) {
    render('링크 만료', hero_icon('unlink', 'warn') . '<h1>링크를 쓸 수 없습니다</h1><p class="sub">재설정 링크는 30분 동안 한 번만 쓸 수 있습니다. 다시 요청해 주세요.</p><p><a class="btn" href="' . h(url('/forgot')) . '">다시 요청하기</a></p>');
}

$error = '';
if (is_post()) {
    $pw = in_raw('password');
    if (!csrf_ok()) $error = CSRF_MESSAGE;
    elseif ($e = valid_password($pw, in_raw('password2'), $acc['login_id'])) $error = $e;
    else {
        $used = tx(function () use ($tok, $acc, $pw): bool {
            // 같은 링크를 동시에 두 번 쓰면 한쪽만 통과한다
            if (q('UPDATE ' . t('email_tokens') . ' SET used_at = NOW() WHERE id = ? AND used_at IS NULL', [$tok['id']])->rowCount() !== 1) return false;
            q('UPDATE ' . t('email_tokens') . " SET used_at = NOW() WHERE account_id = ? AND kind = 'reset' AND used_at IS NULL", [$acc['id']]);
            set_password((int)$acc['id'], $pw, false);
            return true;
        });
        if (!$used) redirect(url('/reset', ['t' => $tokIn]));
        $business = is_super($acc) || (int)$acc['is_account_manager'] === 1
            || (int)val('SELECT COUNT(*) FROM ' . t('grants') . " g JOIN " . t('apps') . " a ON a.code = g.app_code WHERE g.account_id = ? AND g.status = 'active' AND a.signup_mode <> 'open'", [$acc['id']]) > 0;
        audit('password_reset_self', (int)$acc['id'], $business ? '업무 권한 계정' : '', null, $acc);
        clear_session_cookie();
        redirect(url('/login', ['m' => 'reset_done']));
    }
}

$min = (int)setting('password_min');
render('새 비밀번호', hero_icon('key-round') . '<h1>새 비밀번호 정하기</h1><p class="sub">아이디: <b>' . h($acc['login_id']) . '</b></p>' . ($error !== '' ? notice('err', h($error)) : '')
    . '<form method="post" action="' . h(url('/reset', ['t' => $tokIn])) . '">' . csrf_field()
    . '<input type="text" name="username" value="' . h($acc['login_id']) . '" autocomplete="username" hidden>'
    . field('새 비밀번호', 'password', '', 'password', ['autocomplete' => 'new-password', 'required' => true, 'minlength' => $min, 'autofocus' => true], "{$min}자 이상")
    . field('새 비밀번호 확인', 'password2', '', 'password', ['autocomplete' => 'new-password', 'required' => true, 'minlength' => $min])
    . '<div class="actions"><button class="btn primary wide" type="submit">' . icon('check') . '정하기</button></div></form>');
