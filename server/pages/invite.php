<?php
declare(strict_types=1);

// 초대 링크: /invite?t=…  로그인했으면 수락 버튼, 아니면 가입 양식(또는 로그인 링크).
// 수락하면 교인 확인과 그 프로그램의 사용 허가가 함께 되고, 바로 그 프로그램으로 들어간다.
// 사이트 설정에서 본인 가입을 꺼 두어도 초대 링크로는 가입할 수 있다.

$tok = in_get('t', 100);
$inv = find_invite($tok);
if (!$inv || !(int)$inv['app_enabled']) {
    render('초대 링크', hero_icon('unlink', 'warn') . '<h1>초대 링크를 쓸 수 없습니다</h1><p class="sub">기간이 지났거나, 정해진 횟수만큼 쓰였거나, 보낸 분이 거두었습니다. 새 링크를 요청해 주세요.</p><p><a class="btn" href="' . h(url('/')) . '">' . icon('house') . '첫 화면으로</a></p>');
}
$self = url('/invite', ['t' => $tok]);
$go = url('/login', ['app' => $inv['app_code']]);
$intro = app_icon($inv['app_code'], 'lg') . '<h1>' . h($inv['app_name']) . ' 초대</h1><p class="sub">' . ($inv['creator_name'] ? '<b>' . h($inv['creator_name']) . '</b>님이 ' : '') . '<b>' . h($inv['app_name']) . '</b>에 초대했습니다.'
    . ($inv['note'] !== '' ? ' (' . h($inv['note']) . ')' : '') . '</p>';
$sess = current_session();
$error = '';

if (is_post()) {
    if (!csrf_ok()) {
        $error = CSRF_MESSAGE;
    } elseif ($sess && in_post('act', 10) === 'accept') {
        $error = accept_invite($tok, $sess);
        if ($error === '') redirect($go);
    } elseif (!$sess && in_post('act', 10) === 'signup') {
        $f = ['login_id' => in_post('login_id', 50), 'name' => in_post('name', 50), 'phone' => in_post('phone', 30), 'email' => in_post('email', 190), 'member' => false];
        if (!consent_ok()) $error = CONSENT_MESSAGE;
        elseif (throttled('signup')) $error = '짧은 시간에 가입을 너무 많이 시도했습니다. 한 시간 뒤에 다시 시도해 주세요.';
        else {
            $id = create_account($f, in_raw('password'), in_raw('password2'));
            if (is_string($id)) $error = $id;
            else {
                record_attempt('signup');
                $acc = account_by_id($id);
                audit('signup', $id, '초대 링크' . (is_personal_site() ? '' : ', 개인정보 수집·이용 동의'), $inv['app_code'], $acc);
                start_session($id, false);
                send_verify_mail($acc);
                $sess = $acc + ['session_id' => 0]; // 가입은 끝났으므로, 실패해도 수락 화면(다시 시도)으로 보여 준다
                $error = accept_invite($tok, $acc);
                if ($error === '') redirect($go);
            }
        }
    }
}
$err = $error !== '' ? notice('err', h($error)) : '';

if ($sess) {
    render('초대', $intro . $err . '<p>' . h($sess['name']) . '(' . h($sess['login_id']) . ') 계정으로 받습니다.</p>'
        . '<form method="post" action="' . h($self) . '">' . csrf_field() . '<input type="hidden" name="act" value="accept">'
        . '<div class="actions"><button class="btn primary wide" type="submit">' . icon('check') . '초대 받고 들어가기</button></div></form>'
        . '<div class="links"><span>' . post_button(url('/logout', ['next' => $self]), '다른 계정으로 받기', [], 'linkbtn', '', 'log-out') . '</span></div>');
}

$min = (int)setting('password_min');
render('초대', $intro . $err
    . '<p><a class="btn" href="' . h(url('/login', ['next' => $self])) . '">' . icon('log-in') . '이미 계정이 있어요. 로그인하고 받기</a></p>'
    . '<h2>처음이면 가입하고 받기</h2>'
    . '<form method="post" action="' . h($self) . '">' . csrf_field() . '<input type="hidden" name="act" value="signup">'
    . field('이름', 'name', in_post('name', 50), 'text', ['autocomplete' => 'name', 'required' => true, 'maxlength' => 50])
    . field('아이디', 'login_id', in_post('login_id', 50), 'text', ['autocomplete' => 'username', 'required' => true, 'maxlength' => 50, 'autocapitalize' => 'none', 'spellcheck' => 'false'], '영문, 숫자, - _ . @ 로 3자 이상.')
    . field('비밀번호', 'password', '', 'password', ['autocomplete' => 'new-password', 'required' => true, 'minlength' => $min], "{$min}자 이상")
    . field('비밀번호 확인', 'password2', '', 'password', ['autocomplete' => 'new-password', 'required' => true, 'minlength' => $min])
    . field('휴대전화 (선택)', 'phone', in_post('phone', 30), 'tel', ['autocomplete' => 'tel', 'maxlength' => 30])
    . field('이메일 (권장)', 'email', in_post('email', 190), 'email', ['autocomplete' => 'email', 'maxlength' => 190])
    . consent_field()
    . '<div class="actions"><button class="btn primary wide" type="submit">' . icon('user-plus') . '가입하고 들어가기</button></div></form>');
