<?php
declare(strict_types=1);

// 로그인과 프로그램 입장.
//   /login?app=fm&return=/fm/…  프로그램이 보낸 경우: 확인을 마치면 1회용 입장권을 붙여 프로그램으로 돌려보낸다.
//   /login?next=/auth/…         raju-auth 안의 화면으로 돌아가는 경우
//   level=2                      이 작업에 필요한 보안 수준 (프로그램 기본보다 높을 때만)
//   silent=1                     조용한 입장(연결 규칙 6): 들어갈 수 있으면 입장권을 주고, 아니면 화면 없이 프로그램으로 돌려보낸다
// 이미 로그인되어 있으면 사용 허가와 보안 수준만 확인하고, 모자라면 비밀번호를 다시 묻는다.

$appCode = in_get('app', 20);
$app = null;
if ($appCode !== '') {
    $app = app_by_code($appCode);
    if (!$app) render('알 수 없는 프로그램', hero_icon('circle-alert', 'warn') . '<h1>알 수 없는 프로그램입니다</h1><p class="sub">이 프로그램은 raju-auth 에 등록되어 있지 않습니다. 담당자에게 알려 주세요.</p><p><a class="btn" href="' . h(url('/')) . '">' . icon('house') . '첫 화면으로</a></p>');
}
$return = $app ? app_return($app, in_get('return', 2000)) : '';
$nextIn = $app ? null : safe_local_next(in_get('next', 2000));
$next = $nextIn ?? url('/');
$level = max(1, min(3, (int)(in_get('level', 1) ?: 1)));
$need = $app ? max($level, (int)$app['required_level']) : $level;
$self = url('/login', ['app' => $app['code'] ?? null, 'return' => $app ? $return : null, 'next' => $nextIn, 'level' => $level > 1 ? $level : null]);
$keep = ['app' => $app['code'] ?? null, 'return' => $app ? $return : null, 'next' => $nextIn];

$error = '';
$sess = current_session();

// 조용한 입장: 프로그램이 "이미 로그인했으면 들여보내 달라"고 물을 때. 로그인 화면·비밀번호 확인·안내 화면을 띄우지 않는다.
if ($app && !is_post() && in_get('silent', 1) === '1') {
    if ($sess && (int)$sess['must_change_password'] !== 1 && app_access($sess, $app)['allowed'] && level_ok($sess, $need)) send_with_ticket($sess, $app, $return, true);
    redirect($return);
}

if (is_post()) {
    if (!csrf_ok()) {
        $error = CSRF_MESSAGE;
    } elseif (in_post('act', 10) === 'login') {
        $login = in_post('login_id', 50);
        $pw = in_raw('password');
        $remember = !empty($_POST['remember']);
        if ($login === '' || $pw === '') {
            $error = '아이디와 비밀번호를 입력해 주세요.';
        } elseif (throttled('login', $login)) {
            $error = '로그인에 여러 번 실패했습니다. 15분 뒤에 다시 시도해 주세요.';
        } else {
            $acc = account_by_login($login);
            // 없는 아이디도 같은 시간이 걸리게 해서 아이디가 있는지 알 수 없게 한다.
            $ok = $acc ? check_password($acc, $pw) : password_verify($pw, '$2y$12$Eo3MMNIuzZYgKpbX/HsYmeYoYkHbjqo3Trsh2Anl0MUMk1o11CYOe');
            if (!$acc || !$ok) {
                record_attempt('login', $login);
                if ($acc) audit('login_fail', (int)$acc['id'], '', $app['code'] ?? null, ['id' => null, 'name' => '']);
                $error = '아이디나 비밀번호가 맞지 않습니다.';
            } elseif ($acc['status'] !== 'active') {
                $error = $acc['status'] === 'suspended' ? '정지된 계정입니다. 담당자에게 문의해 주세요.' : '탈퇴를 신청한 계정입니다. 다시 쓰려면 담당자에게 문의해 주세요.';
            } elseif (temp_password_expired($acc)) {
                $error = '임시 비밀번호의 기한(' . TEMP_PASSWORD_DAYS . '일)이 지났습니다. 담당자에게 새로 요청해 주세요.';
            } else {
                clear_attempts('login', $login);
                if ($sess) end_current_session();
                start_session((int)$acc['id'], $remember);
                audit('login', (int)$acc['id'], $remember ? '로그인 유지' : '', $app['code'] ?? null, $acc);
                redirect($self);
            }
        }
    } elseif (in_post('act', 10) === 'reauth' && $sess) {
        $pw = in_raw('password');
        if (throttled('reauth', $sess['login_id'])) {
            $error = '여러 번 틀렸습니다. 15분 뒤에 다시 시도해 주세요.';
        } elseif ($pw === '' || !check_password($sess, $pw)) {
            record_attempt('reauth', $sess['login_id']);
            $error = '비밀번호가 맞지 않습니다.';
        } else {
            clear_attempts('reauth', $sess['login_id']);
            mark_reauth((int)$sess['session_id']);
            audit('reauth', (int)$sess['id'], '', $app['code'] ?? null);
            redirect($self);
        }
    }
}

$err = $error !== '' ? notice('err', h($error)) : '';

// ===== 로그인되어 있을 때 =====
if ($sess) {
    if ((int)$sess['must_change_password'] === 1) redirect(url('/password', ['next' => $self]));

    if ($app) {
        $access = app_access($sess, $app);
        if (!$access['allowed']) {
            $msg = RajuAuthClient::denyMessage($access['reason'], (string)$app['name'], site_member_word());
            $extra = '';
            if ($access['reason'] === 'no_grant' && $sess['member_status'] === 'verified') {
                $extra = post_button(url('/'), $app['name'] . ' 사용 신청', ['act' => 'request_grant', 'app' => $app['code']], 'btn primary', '', 'send');
            } elseif ($access['reason'] === 'member_unverified' || ($access['reason'] === 'no_grant' && $sess['member_status'] !== 'verified')) {
                $extra = '<p class="sub">먼저 <a href="' . h(url('/')) . '">첫 화면</a>에서 ' . site_member_word() . ' 확인을 요청해 주세요. 담당자가 확인한 뒤 사용을 신청할 수 있습니다.</p>';
            }
            render('사용 허가 필요', app_icon($app['code'], 'lg') . '<h1>' . h($app['name']) . '</h1>' . notice('warn', h($msg)) . $extra
                . '<div class="actions"><a class="btn" href="' . h(url('/')) . '">' . icon('house') . '첫 화면으로</a>'
                . post_button(url('/logout', ['next' => $self]), '다른 계정으로 로그인', [], 'btn', '', 'log-out') . '</div>');
        }
    }

    if (!level_ok($sess, $need)) {
        $what = $app ? h($app['name']) . '에 들어가기 전에' : '이 화면을 열기 전에';
        render('비밀번호 확인', hero_icon('key-round') . '<h1>비밀번호 확인</h1><p class="sub">' . h($sess['name']) . '님, 보안을 위해 ' . $what . ' 비밀번호를 다시 입력해 주세요.</p>' . $err
            . '<form method="post" action="' . h($self) . '">' . csrf_field() . '<input type="hidden" name="act" value="reauth">'
            . '<input type="text" name="username" value="' . h($sess['login_id']) . '" autocomplete="username" hidden>'
            . field('비밀번호', 'password', '', 'password', ['autocomplete' => 'current-password', 'required' => true, 'autofocus' => true])
            . '<div class="actions"><button class="btn primary wide" type="submit">' . icon('check') . '확인</button></div></form>'
            . '<div class="links"><span>' . post_button(url('/logout', ['next' => $self]), '다른 계정으로 로그인', [], 'linkbtn', '', 'log-out') . '</span></div>');
    }

    if ($app) send_with_ticket($sess, $app, $return);
    if ($need >= 2) touch_level2($sess);
    redirect($next);
}

// ===== 로그인 화면 =====
$forgot = mail_enabled()
    ? '<a href="' . h(url('/forgot')) . '">' . icon('key-round') . '비밀번호를 잊었어요</a>'
    : '<span class="muted">' . icon('key-round') . '비밀번호를 잊었으면 담당자에게 임시 비밀번호를 요청하세요.</span>';
$signup = setting('signup_enabled') ? '<a href="' . h(url('/signup', $keep)) . '">' . icon('user-plus') . '처음이세요? 가입하기</a>' : '';
$demoHint = in_get('demo', 1) === '1' && demo_account() ? notice('info', '체험 계정: 아이디 <b>' . DEMO_LOGIN . '</b>, 비밀번호 <b>' . DEMO_PASSWORD . '</b>') : '';
$intro = $app ? '<p class="sub"><b>' . h($app['name']) . '</b>에 들어가려면 로그인해 주세요.</p>' : '<p class="sub">한 계정으로 ' . (setting('site_kind') === 'personal' ? '내' : (setting('site_kind') === 'church' ? '교회의' : '이 사이트의')) . ' 모든 프로그램을 씁니다.</p>';

render('로그인', ($app ? app_icon($app['code'], 'lg') : '') . '<h1>로그인</h1>' . $intro . flash_html() . $demoHint . $err
    . '<form method="post" action="' . h($self) . '">' . csrf_field() . '<input type="hidden" name="act" value="login">'
    . field('아이디', 'login_id', in_post('login_id', 50) ?: ($demoHint !== '' ? DEMO_LOGIN : ''), 'text', ['autocomplete' => 'username', 'required' => true, 'autofocus' => true, 'autocapitalize' => 'none', 'spellcheck' => 'false'])
    . field('비밀번호', 'password', '', 'password', ['autocomplete' => 'current-password', 'required' => true])
    . checkbox('로그인 유지 (' . (int)setting('remember_days') . '일)', 'remember', !empty($_POST['remember']), '공용 컴퓨터에서는 고르지 마세요. 업무 프로그램은 들어갈 때 비밀번호를 다시 묻습니다.')
    . '<div class="actions"><button class="btn primary wide" type="submit">' . icon('log-in') . '로그인</button></div></form>'
    . '<div class="links">' . $signup . $forgot . '</div>');
