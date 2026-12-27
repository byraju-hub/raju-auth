<?php
declare(strict_types=1);

// 비밀번호를 잊었을 때: 확인을 마친 이메일로 재설정 링크를 보낸다(메일이 켜져 있을 때만).
// 이메일이 등록되어 있는지는 알려 주지 않는다. 메일에 아이디도 적어 보내므로 아이디를 잊은 사람도 찾을 수 있다.

if (!mail_enabled()) {
    render('비밀번호 찾기', hero_icon('key-round') . '<h1>비밀번호를 잊었을 때</h1><p class="sub">담당자에게 임시 비밀번호를 요청해 주세요. 임시 비밀번호로 로그인하면 바로 새 비밀번호를 정합니다.</p><p><a class="btn" href="' . h(url('/login')) . '">' . icon('log-in') . '로그인으로</a></p>');
}

$done = false;
$error = '';
if (is_post()) {
    $email = in_post('email', 190);
    if (!csrf_ok()) $error = CSRF_MESSAGE;
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = '이메일 주소를 확인해 주세요.';
    elseif (throttled('reset', $email)) $done = true; // 한도를 넘어도 같은 안내를 보여 준다
    else {
        record_attempt('reset', $email);
        $acc = row('SELECT * FROM ' . t('accounts') . " WHERE verified_email = ? AND status = 'active'", [$email]);
        if ($acc && absolute_url('/') !== '') {
            $email = (string)$acc['verified_email']; // 대소문자를 다르게 적었어도 확인을 마친 주소로 보낸다
            $tok = new_email_token((int)$acc['id'], 'reset', $email);
            $link = absolute_url(url('/reset', ['t' => $tok]));
            send_mail($email, '[' . (site_name() ?: 'raju-auth') . '] 비밀번호 재설정',
                "{$acc['name']}님, 비밀번호 재설정을 요청하셨습니다.\n\n아이디: {$acc['login_id']}\n\n아래 링크에서 새 비밀번호를 정해 주세요. 30분 동안 한 번만 쓸 수 있습니다.\n{$link}\n\n직접 요청하지 않았다면 이 메일을 지워 주세요. 비밀번호는 바뀌지 않습니다.");
        }
        $done = true;
    }
}

if ($done) {
    render('메일을 보냈습니다', hero_icon('mail', 'ok') . '<h1>메일을 확인해 주세요</h1>' . notice('ok', '등록된 이메일이면 재설정 메일을 보냈습니다. 메일에 아이디도 적혀 있습니다.')
        . '<p class="sub">몇 분 안에 오지 않으면 스팸함을 확인하거나 담당자에게 임시 비밀번호를 요청해 주세요.</p><p><a class="btn" href="' . h(url('/login')) . '">' . icon('log-in') . '로그인으로</a></p>');
}

render('비밀번호 찾기', hero_icon('key-round') . '<h1>비밀번호를 잊었을 때</h1><p class="sub">확인을 마친 이메일을 적으면 아이디와 재설정 링크를 보냅니다.</p>' . ($error !== '' ? notice('err', h($error)) : '')
    . '<form method="post" action="' . h(url('/forgot')) . '">' . csrf_field()
    . field('이메일', 'email', in_post('email', 190), 'email', ['autocomplete' => 'email', 'required' => true, 'autofocus' => true])
    . '<div class="actions"><button class="btn primary" type="submit">' . icon('send') . '재설정 메일 받기</button><a class="btn" href="' . h(url('/login')) . '">취소</a></div></form>'
    . '<p class="muted">이메일을 등록하지 않았거나 확인하지 않았다면 담당자에게 임시 비밀번호를 요청해 주세요.</p>');
