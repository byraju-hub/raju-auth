<?php
declare(strict_types=1);

// 본인 가입. 가입하는 즉시 계정을 쓸 수 있고, "가입 즉시 사용" 프로그램(예: 성경통독)이 바로 열린다.
// "교인입니다"를 고르면 교인 확인 요청이 계정 담당에게 간다. 업무 프로그램은 교인 확인 뒤 따로 허가받는다.

$keep = ['app' => app_by_code(in_get('app', 20))['code'] ?? null, 'return' => in_get('return', 2000) ?: null, 'next' => safe_local_next(in_get('next', 2000))];

if (!setting('signup_enabled')) {
    render('가입', '<h1>가입</h1>' . notice('warn', '지금은 가입을 받지 않습니다. 담당자에게 문의해 주세요.') . '<p><a class="btn" href="' . h(url('/login', $keep)) . '">로그인으로</a></p>');
}
if (current_session()) redirect(url('/'));

$error = '';
$f = ['login_id' => in_post('login_id', 50), 'name' => in_post('name', 50), 'phone' => in_post('phone', 30), 'email' => in_post('email', 190), 'member' => !empty($_POST['member'])];

if (is_post()) {
    if (!csrf_ok()) $error = CSRF_MESSAGE;
    elseif (throttled('signup')) $error = '짧은 시간에 가입을 너무 많이 시도했습니다. 한 시간 뒤에 다시 시도해 주세요.';
    elseif ($e = valid_login_id($f['login_id'])) $error = $e;
    elseif ($e = valid_name($f['name'])) $error = $e;
    elseif (!valid_email($f['email'])) $error = '이메일 주소를 확인해 주세요.';
    elseif ($e = valid_password(in_raw('password'), in_raw('password2'), $f['login_id'])) $error = $e;
    elseif (account_by_login($f['login_id'])) $error = '이미 쓰고 있는 아이디입니다. 다른 아이디를 골라 주세요.';
    else {
        record_attempt('signup');
        try {
            $id = insert_id('INSERT INTO ' . t('accounts') . ' (login_id, password_hash, name, phone, email, member_status, member_requested_at, password_changed_at) VALUES (?,?,?,?,?,?,?,NOW())', [
                $f['login_id'], password_hash(in_raw('password'), PASSWORD_DEFAULT), $f['name'], $f['phone'], $f['email'],
                $f['member'] ? 'requested' : 'none', $f['member'] ? date('Y-m-d H:i:s') : null,
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') throw $e;
            $id = 0; // 같은 아이디가 동시에 만들어진 경우
        }
        if ($id === 0) {
            $error = '이미 쓰고 있는 아이디입니다. 다른 아이디를 골라 주세요.';
        } else {
            $acc = account_by_id($id);
            audit('signup', $id, $f['member'] ? '교인 확인 요청' : '', $keep['app'], $acc);
            if ($f['member']) audit('member_request', $id, '', null, $acc);
            start_session($id, false);
            send_verify_mail($acc);
            // 프로그램에서 왔으면 그 프로그램으로 (허가가 필요하면 로그인 화면이 안내한다)
            redirect($keep['app'] ? url('/login', $keep) : url('/', ['m' => 'welcome']));
        }
    }
}

$err = $error !== '' ? notice('err', h($error)) : '';
$min = (int)setting('password_min');
$emailHint = mail_enabled()
    ? '비밀번호를 잊었을 때 재설정 메일을 받는 주소입니다. 가입한 뒤 확인 메일의 링크를 눌러야 쓸 수 있습니다.'
    : '적지 않아도 됩니다. 비밀번호를 잊으면 담당자에게 임시 비밀번호를 받아야 합니다.';

render('가입', '<h1>가입</h1><p class="sub">가입하면 바로 쓸 수 있는 프로그램이 열립니다. 교적·재정 같은 업무 프로그램은 교인 확인과 담당자 허가를 받은 뒤 씁니다.</p>' . $err
    . '<form method="post" action="' . h(url('/signup', $keep)) . '" autocomplete="on">' . csrf_field()
    . field('이름', 'name', $f['name'], 'text', ['autocomplete' => 'name', 'required' => true, 'maxlength' => 50])
    . field('아이디', 'login_id', $f['login_id'], 'text', ['autocomplete' => 'username', 'required' => true, 'maxlength' => 50, 'autocapitalize' => 'none', 'spellcheck' => 'false'], '로그인할 때 쓰는 이름입니다. 영문, 숫자, - _ . @ 로 3자 이상.')
    . field('비밀번호', 'password', '', 'password', ['autocomplete' => 'new-password', 'required' => true, 'minlength' => $min], "{$min}자 이상")
    . field('비밀번호 확인', 'password2', '', 'password', ['autocomplete' => 'new-password', 'required' => true, 'minlength' => $min])
    . field('휴대전화 (선택)', 'phone', $f['phone'], 'tel', ['autocomplete' => 'tel', 'maxlength' => 30])
    . field('이메일 (권장)', 'email', $f['email'], 'email', ['autocomplete' => 'email', 'maxlength' => 190], $emailHint)
    . checkbox((site_name() !== '' ? site_name() : '이 교회') . ' 교인입니다', 'member', $f['member'], '고르면 담당자가 본인을 확인하고 교적의 교인과 연결합니다. 교회 밖에서 가입하는 분은 고르지 않아도 됩니다.')
    . '<div class="actions"><button class="btn primary wide" type="submit">가입하기</button></div></form>'
    . '<div class="links"><a href="' . h(url('/login', $keep)) . '">이미 계정이 있어요. 로그인</a></div>');
