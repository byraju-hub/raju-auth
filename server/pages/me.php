<?php
declare(strict_types=1);

// 내 정보: 이름·연락처·이메일, 비밀번호 변경, 로그인한 기기, 최근 로그인 기록.

$me = require_login();
$error = '';

if (is_post()) {
    $act = in_post('act', 20);
    if (!csrf_ok()) {
        $error = CSRF_MESSAGE;
    } elseif (is_demo($me)) {
        $error = '체험 계정은 바꿀 수 없습니다.';
    } elseif ($act === 'profile') {
        $name = in_post('name', 50);
        $phone = in_post('phone', 30);
        $email = in_post('email', 190);
        $changedEmail = $email !== $me['email'];
        $willSend = $changedEmail && $email !== '' && mail_enabled(); // 새 주소로 확인 메일이 나간다
        if ($e = valid_name($name)) $error = $e;
        elseif (!valid_email($email)) $error = '이메일 주소를 확인해 주세요.';
        elseif ($willSend && throttled('reset', 'verify:' . $me['id'])) $error = '확인 메일을 너무 자주 요청했습니다. 한 시간 뒤에 다시 시도해 주세요.';
        elseif ($changedEmail && throttled('reauth', $me['login_id'])) $error = '여러 번 틀렸습니다. 15분 뒤에 다시 시도해 주세요.';
        elseif ($changedEmail && !check_password($me, in_raw('current'))) {
            // 이메일은 비밀번호 재설정에 쓰이므로, 바꿀 때는 비밀번호를 다시 확인한다
            record_attempt('reauth', $me['login_id']);
            $error = '이메일을 바꾸려면 지금 비밀번호를 입력해 주세요.';
        } else {
            if ($changedEmail) clear_attempts('reauth', $me['login_id']);
            // 확인을 마친 이메일이 있었다면 그 주소로 변경을 알린다
            if ($changedEmail && (string)$me['verified_email'] !== '') {
                send_mail((string)$me['verified_email'], '[' . (site_name() ?: 'raju-auth') . '] 이메일이 바뀌었습니다',
                    "{$me['name']}님, 계정({$me['login_id']})의 이메일이 바뀌었습니다.

직접 바꾸지 않았다면 담당자에게 바로 알려 주세요.");
            }
            // 이메일을 바꾸면 확인을 다시 받는다. (확인 전 이메일로는 재설정 메일을 보내지 않는다)
            q('UPDATE ' . t('accounts') . ' SET name = ?, phone = ?, email = ?' . ($changedEmail ? ', verified_email = NULL' : '') . ' WHERE id = ?', [$name, $phone, $email, $me['id']]);
            audit('profile_update', (int)$me['id'], $changedEmail ? '이메일 변경' : '');
            if ($willSend) record_attempt('reset', 'verify:' . $me['id']);
            if ($willSend && send_verify_mail(account_by_id((int)$me['id']))) redirect(url('/me', ['m' => 'email_sent']));
            redirect(url('/me', ['m' => 'saved']));
        }
    } elseif ($act === 'resend' && mail_enabled() && $me['email'] !== '' && $me['verified_email'] !== $me['email']) {
        if (throttled('reset', 'verify:' . $me['id'])) $error = '확인 메일을 너무 자주 요청했습니다. 한 시간 뒤에 다시 시도해 주세요.';
        else {
            record_attempt('reset', 'verify:' . $me['id']);
            if (send_verify_mail($me)) redirect(url('/me', ['m' => 'email_sent']));
            $error = '메일을 보내지 못했습니다. 잠시 뒤 다시 시도해 주세요.';
        }
    } elseif ($act === 'others_out') {
        $n = revoke_sessions((int)$me['id'], (int)$me['session_id']);
        audit('sessions_revoked', (int)$me['id'], "{$n}개");
        redirect(url('/me', ['m' => 'others_out']));
    } elseif ($act === 'withdraw') {
        if (is_super($me) && active_super_count() <= 1) $error = '마지막 최고관리자는 탈퇴할 수 없습니다. 먼저 다른 최고관리자를 지정해 주세요.';
        elseif (throttled('reauth', $me['login_id'])) $error = '여러 번 틀렸습니다. 15분 뒤에 다시 시도해 주세요.';
        elseif (!check_password($me, in_raw('withdraw_pw'))) {
            record_attempt('reauth', $me['login_id']);
            $error = '탈퇴하려면 지금 비밀번호를 입력해 주세요.';
        } else {
            q('UPDATE ' . t('accounts') . " SET status = 'withdrawn' WHERE id = ?", [$me['id']]);
            audit('account_withdraw', (int)$me['id']);
            revoke_sessions((int)$me['id']);
            clear_session_cookie();
            redirect(url('/login', ['m' => 'withdrawn']));
        }
    }
}

// 이메일 상태
$emailState = '';
if ($me['email'] !== '') {
    if ($me['verified_email'] === $me['email']) $emailState = '<span class="tag ok">' . icon('check') . '확인됨</span>';
    elseif (mail_enabled()) $emailState = '<span class="tag warn">확인 전</span> ' . post_button(url('/me'), '확인 메일 다시 보내기', ['act' => 'resend'], 'linkbtn', '', 'send');
}

// 로그인한 기기
$sessions = rows('SELECT id, created_at, last_seen_at, ip, user_agent, remember FROM ' . t('sessions') . ' WHERE account_id = ? AND revoked_at IS NULL AND expires_at > NOW() ORDER BY last_seen_at DESC LIMIT 20', [$me['id']]);
$srows = '';
foreach ($sessions as $s) {
    $this1 = (int)$s['id'] === (int)$me['session_id'];
    $label = device_label((string)$s['user_agent']);
    $phone = preg_match('/iPhone|Android/', (string)$s['user_agent']) === 1;
    $srows .= '<li><span class="app-icon c-slate">' . icon($phone ? 'smartphone' : 'monitor') . '</span><span class="grow"><span>' . h($label)
        . ($this1 ? ' <span class="tag ok">이 기기</span>' : '') . ($s['remember'] ? ' <span class="tag">로그인 유지</span>' : '') . '</span>'
        . '<span class="muted small">마지막 사용 ' . h(fmt_dt($s['last_seen_at'])) . ' · ' . h($s['ip']) . '</span></span></li>';
}

// 최근 로그인 기록
$logs = rows('SELECT action, app_code, ip, created_at FROM ' . t('audit_log') . " WHERE target_id = ? AND action IN ('login','login_fail','password_change','temp_password','password_reset_self') ORDER BY id DESC LIMIT 10", [$me['id']]);
$lrows = '';
foreach ($logs as $l) {
    $mark = ['login' => 'log-in', 'login_fail' => 'circle-alert'][$l['action']] ?? 'key-round';
    $lrows .= '<tr><td><span class="cell">' . icon($mark) . h(action_label($l['action'])) . '</span></td><td class="nowrap">' . h(fmt_dt($l['created_at'])) . '</td><td class="muted nowrap opt">' . h($l['ip']) . '</td></tr>';
}

function device_label(string $ua): string
{
    $os = match (true) {
        str_contains($ua, 'iPhone') => 'iPhone', str_contains($ua, 'iPad') => 'iPad', str_contains($ua, 'Android') => 'Android',
        str_contains($ua, 'Windows') => 'Windows', str_contains($ua, 'Mac OS') => 'Mac', default => '기타 기기',
    };
    $br = match (true) {
        str_contains($ua, 'KAKAOTALK') => '카카오톡', str_contains($ua, 'NAVER') => '네이버', str_contains($ua, 'SamsungBrowser') => '삼성 인터넷',
        str_contains($ua, 'Edg/') => 'Edge', str_contains($ua, 'Chrome') => 'Chrome', str_contains($ua, 'Firefox') => 'Firefox', str_contains($ua, 'Safari') => 'Safari', default => '',
    };
    return trim($os . ' ' . $br);
}

// 체험 계정은 여러 사람이 함께 쓰므로 다른 사람의 접속 기록(IP·기기)을 보이지 않는다
$private = is_demo($me) ? '' : section_card('로그인한 기기', 'monitor', '<ul class="list">' . $srows . '</ul>'
        . (count($sessions) > 1 ? '<div class="actions">' . post_button(url('/me'), '다른 기기 모두 로그아웃', ['act' => 'others_out'], 'btn', '', 'log-out') . '</div>' : ''))
    . section_card('최근 기록', 'history', $lrows !== '' ? '<div class="tbl-wrap"><table class="tbl"><tbody>' . $lrows . '</tbody></table></div>' : empty_state('기록이 없습니다.', 'history'))
    . section_card('탈퇴', 'user-x', '<p class="sub">탈퇴를 신청하면 바로 모든 프로그램에서 로그아웃되고 로그인할 수 없습니다. 담당자가 확인한 뒤 이름, 연락처, 접속 기록을 지웁니다. 각 프로그램에 남긴 글과 업무 기록은 지워지지 않습니다.</p>'
        . '<form method="post" action="' . h(url('/me')) . '" class="measure" data-confirm="탈퇴를 신청할까요? 바로 로그아웃되고 이 계정으로 로그인할 수 없습니다.">' . csrf_field() . '<input type="hidden" name="act" value="withdraw">'
        . field('지금 비밀번호', 'withdraw_pw', '', 'password', ['autocomplete' => 'current-password', 'required' => true])
        . '<div class="actions"><button class="btn danger" type="submit">' . icon('user-x') . '탈퇴 신청</button></div></form>');

$memberText = member_label($me['member_status']);

render_app('내 정보', '<div class="head">' . avatar((string)$me['name'], 'lg') . '<div class="grow"><h1>내 정보</h1><p class="muted">아이디 ' . h($me['login_id']) . '</p></div>'
    . '<span class="tag' . ($me['member_status'] === 'verified' ? ' ok' : ($me['member_status'] === 'requested' ? ' warn' : '')) . '">' . icon($me['member_status'] === 'verified' ? 'user-check' : 'user-round') . h($memberText) . '</span></div>'
    . flash_html() . ($error !== '' ? notice('err', h($error)) : '')
    . section_card('기본 정보', 'id-card', '<form method="post" action="' . h(url('/me')) . '" class="measure">' . csrf_field() . '<input type="hidden" name="act" value="profile">'
        . field('이름', 'name', $me['name'], 'text', ['autocomplete' => 'name', 'required' => true, 'maxlength' => 50])
        . field('휴대전화', 'phone', $me['phone'], 'tel', ['autocomplete' => 'tel', 'maxlength' => 30])
        . field('이메일', 'email', $me['email'], 'email', ['autocomplete' => 'email', 'maxlength' => 190], $emailState)
        . field('지금 비밀번호 (이메일을 바꿀 때만)', 'current', '', 'password', ['autocomplete' => 'current-password'], '이메일은 비밀번호를 잊었을 때 쓰이므로, 바꿀 때 비밀번호를 한 번 더 확인합니다.')
        . '<div class="actions"><button class="btn primary" type="submit">' . icon('save') . '저장</button><a class="btn" href="' . h(url('/password')) . '">' . icon('key-round') . '비밀번호 변경</a></div></form>') . $private);
