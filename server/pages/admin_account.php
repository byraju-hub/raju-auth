<?php
declare(strict_types=1);

// 관리 › 계정 한 개: 교인 확인·연결, 임시 비밀번호, 정지, 관리 역할, 프로그램 사용 허가.

require __DIR__ . '/_admin.php';

$id = (int)in_get('id', 10);
$acc = $id > 0 ? account_by_id($id) : null;
if (!$acc) {
    http_response_code(404);
    render('없는 계정', admin_tabs($me, 'accounts') . '<h1>없는 계정입니다</h1><p><a class="btn" href="' . h(url('/admin/accounts')) . '">목록으로</a></p>', true);
}
$self = url('/admin/account', ['id' => $id]);
$canAcc = can_manage_account($me, $acc);
$isSelf = (int)$me['id'] === $id;
$error = '';
$tempShown = '';

if (is_post()) {
    $error = admin_post_error();
    $act = in_post('act', 30);
    $appCode = in_post('app', 20);
    if ($error === '') {
        $error = (function () use ($act, $appCode, $acc, $me, $canAcc, $isSelf, $id, &$tempShown): string {
            switch ($act) {
                case 'member_verify':
                    if (!$canAcc) return '권한이 없습니다.';
                    $pid = in_post('person_id', 10);
                    if ($pid !== '' && !ctype_digit($pid)) return '교인 번호는 숫자로 적어 주세요.';
                    q('UPDATE ' . t('accounts') . " SET member_status = 'verified', member_verified_by = ?, member_verified_at = NOW(), person_id = ? WHERE id = ?",
                        [$me['id'], $pid === '' ? null : (int)$pid, $id]);
                    audit('member_verify', $id, $pid !== '' ? "교인 번호 $pid" : '');
                    return '';
                case 'member_unverify':
                    if (!$canAcc) return '권한이 없습니다.';
                    q('UPDATE ' . t('accounts') . " SET member_status = 'none', member_verified_by = NULL, member_verified_at = NULL, person_id = NULL WHERE id = ?", [$id]);
                    audit('member_unverify', $id);
                    return '';
                case 'person_link':
                    if (!$canAcc) return '권한이 없습니다.';
                    $pid = in_post('person_id', 10);
                    if ($pid !== '' && !ctype_digit($pid)) return '교인 번호는 숫자로 적어 주세요.';
                    q('UPDATE ' . t('accounts') . ' SET person_id = ? WHERE id = ?', [$pid === '' ? null : (int)$pid, $id]);
                    audit('person_link', $id, $pid === '' ? '연결 해제' : "교인 번호 $pid");
                    return '';
                case 'temp_password':
                    if (!$canAcc || $isSelf) return '권한이 없습니다.';
                    $pw = temp_password();
                    set_password($id, $pw, true);
                    audit('temp_password', $id);
                    $tempShown = $pw;
                    return '';
                case 'suspend':
                case 'activate':
                    if (!$canAcc || $isSelf) return '자기 계정은 정지할 수 없습니다.';
                    if ($act === 'suspend' && is_super($acc) && active_super_count() <= 1) return '마지막 최고관리자는 정지할 수 없습니다.';
                    q('UPDATE ' . t('accounts') . ' SET status = ? WHERE id = ?', [$act === 'suspend' ? 'suspended' : 'active', $id]);
                    if ($act === 'suspend') revoke_sessions($id);
                    audit($act === 'suspend' ? 'account_suspend' : 'account_activate', $id);
                    return '';
                case 'note':
                    if (!$canAcc) return '권한이 없습니다.';
                    q('UPDATE ' . t('accounts') . ' SET note = ? WHERE id = ?', [in_post('note', 255), $id]);
                    audit('note_update', $id);
                    return '';
                case 'super_set':
                case 'super_unset':
                    if (!is_super($me)) return '최고관리자만 할 수 있습니다.';
                    if ($act === 'super_unset' && active_super_count() <= 1 && is_super($acc)) return '마지막 최고관리자는 해제할 수 없습니다.';
                    if ($act === 'super_set' && $acc['status'] !== 'active') return '사용 중인 계정만 지정할 수 있습니다.';
                    q('UPDATE ' . t('accounts') . ' SET is_super = ? WHERE id = ?', [$act === 'super_set' ? 1 : 0, $id]);
                    audit($act, $id);
                    return '';
                case 'manager_set':
                case 'manager_unset':
                    if (!is_super($me)) return '최고관리자만 할 수 있습니다.';
                    q('UPDATE ' . t('accounts') . ' SET is_account_manager = ? WHERE id = ?', [$act === 'manager_set' ? 1 : 0, $id]);
                    audit($act, $id);
                    return '';
                case 'grant_active':
                case 'grant_suspend':
                case 'grant_remove':
                    $app = app_by_code($appCode);
                    if (!$app || !can_manage_app($me, $app['code'])) return '이 프로그램의 사용 허가를 정할 권한이 없습니다.';
                    if ($isSelf && !is_super($me)) return '자기 계정의 사용 허가는 바꿀 수 없습니다.';
                    if ($act === 'grant_active' && $app['signup_mode'] === 'approval' && $acc['member_status'] !== 'verified') return '교인 확인을 마친 계정에만 허가할 수 있습니다.';
                    $g = grant_of($id, $app['code']);
                    if ((int)($g['is_manager'] ?? 0) === 1 && !is_super($me)) return '프로그램 책임자의 허가는 최고관리자만 바꿀 수 있습니다.';
                    if ($act === 'grant_remove') {
                        q('DELETE FROM ' . t('grants') . ' WHERE account_id = ? AND app_code = ?', [$id, $app['code']]);
                    } else {
                        q('INSERT INTO ' . t('grants') . ' (account_id, app_code, status, decided_by, decided_at) VALUES (?, ?, ?, ?, NOW())
                           ON DUPLICATE KEY UPDATE status = VALUES(status), decided_by = VALUES(decided_by), decided_at = NOW()' . ($act === 'grant_suspend' ? ', is_manager = 0' : ''),
                            [$id, $app['code'], $act === 'grant_active' ? 'active' : 'suspended', $me['id']]);
                    }
                    audit($act, $id, '', $app['code']);
                    return '';
                case 'app_manager_set':
                case 'app_manager_unset':
                    if (!is_super($me)) return '프로그램 책임자는 최고관리자가 정합니다.';
                    $app = app_by_code($appCode);
                    if (!$app) return '없는 프로그램입니다.';
                    if ($act === 'app_manager_set') {
                        if ($app['signup_mode'] === 'approval' && $acc['member_status'] !== 'verified') return '교인 확인을 마친 계정만 책임자로 정할 수 있습니다.';
                        q('INSERT INTO ' . t('grants') . " (account_id, app_code, status, is_manager, decided_by, decided_at) VALUES (?, ?, 'active', 1, ?, NOW())
                           ON DUPLICATE KEY UPDATE status = 'active', is_manager = 1, decided_by = VALUES(decided_by), decided_at = NOW()", [$id, $app['code'], $me['id']]);
                    } else {
                        q('UPDATE ' . t('grants') . ' SET is_manager = 0, decided_by = ?, decided_at = NOW() WHERE account_id = ? AND app_code = ?', [$me['id'], $id, $app['code']]);
                    }
                    audit($act, $id, '', $app['code']);
                    return '';
            }
            return '알 수 없는 요청입니다.';
        })();
    }
    if ($error === '' && $tempShown === '') redirect($self . '&m=saved');
    $acc = account_by_id($id);
}

// ===== 화면 =====
$out = admin_tabs($me, 'accounts') . '<p><a href="' . h(url('/admin/accounts')) . '">← 계정 목록</a></p>'
    . '<h1>' . h($acc['name']) . ' <span class="muted">' . h($acc['login_id']) . '</span></h1>' . flash_html()
    . ($error !== '' ? notice('err', h($error)) : '');

if ($tempShown !== '') {
    $out .= notice('ok', '임시 비밀번호: <b class="mono big">' . h($tempShown) . '</b><br>이 화면을 닫으면 다시 볼 수 없습니다. 본인에게 직접 알려 주세요. 로그인하면 바로 새 비밀번호를 정하게 됩니다. 이 계정의 다른 로그인은 모두 끝났습니다.');
}

$facts = [
    '상태' => STATUS_LABELS[$acc['status']],
    '교인 확인' => MEMBER_LABELS[$acc['member_status']] . ($acc['member_verified_at'] ? ' (' . substr((string)$acc['member_verified_at'], 0, 10) . ')' : ''),
    '교적 교인 번호' => $acc['person_id'] === null ? '연결 안 됨' : (string)$acc['person_id'],
    '가입' => fmt_dt($acc['created_at']),
    '마지막 로그인' => fmt_dt($acc['last_login_at']) ?: '-',
];
// 연락처는 계정을 다루는 사람에게만 보인다. (프로그램 책임자는 사용 허가만 정한다)
if (can_manage_accounts($me)) {
    $facts['휴대전화'] = $acc['phone'] ?: '-';
    $facts['이메일'] = $acc['email'] === '' ? '-' : $acc['email'] . ($acc['verified_email'] === $acc['email'] ? ' (확인됨)' : ' (확인 전)');
}
$out .= '<dl class="facts">';
foreach ($facts as $k => $v) $out .= '<dt>' . h($k) . '</dt><dd>' . h($v) . '</dd>';
$out .= '</dl>';
if ((int)$acc['must_change_password']) $out .= notice('info', '임시 비밀번호를 받았고 아직 새 비밀번호를 정하지 않았습니다.');

// 교인 확인
if ($canAcc) {
    $out .= '<h2>교인 확인</h2>';
    if ($acc['member_status'] !== 'verified') {
        $out .= ($acc['member_status'] === 'requested' ? '<p class="sub">' . h(fmt_dt($acc['member_requested_at'])) . '에 확인을 요청했습니다. 본인인지 확인한 뒤 교적의 교인 번호와 연결해 주세요.</p>' : '<p class="sub">본인을 확인했으면 교인으로 표시합니다.</p>')
            . '<form method="post" action="' . h($self) . '" class="row-form">' . csrf_field() . '<input type="hidden" name="act" value="member_verify">'
            . field('교적 교인 번호 (선택)', 'person_id', '', 'text', ['inputmode' => 'numeric', 'maxlength' => 10])
            . '<button class="btn primary" type="submit">교인 확인</button></form>';
    } else {
        $out .= '<form method="post" action="' . h($self) . '" class="row-form">' . csrf_field() . '<input type="hidden" name="act" value="person_link">'
            . field('교적 교인 번호', 'person_id', $acc['person_id'] === null ? '' : (string)$acc['person_id'], 'text', ['inputmode' => 'numeric', 'maxlength' => 10])
            . '<button class="btn" type="submit">연결 저장</button></form>'
            . '<div class="actions">' . post_button($self, '교인 확인 취소', ['act' => 'member_unverify'], 'btn danger', '교인 확인을 취소하면 담당자 허가가 필요한 프로그램을 쓸 수 없게 됩니다. 취소할까요?') . '</div>';
    }
}

// 프로그램 사용 허가
$grants = grants_of($id);
$apps = all_apps();
if ($apps) {
    $trs = '';
    foreach ($apps as $app) {
        $g = $grants[$app['code']] ?? null;
        $a = app_access($acc, $app, $g);
        $state = $a['allowed'] ? '<span class="tag ok">사용 가능</span>' : '<span class="muted">' . h(RajuAuthClient::denyMessage($a['reason'], $app['name'])) . '</span>';
        if ($a['manager']) $state .= ' <span class="tag strong">책임자</span>';
        $btns = '';
        if (can_manage_app($me, $app['code']) && !$isSelf) {
            $f = ['app' => $app['code']];
            $gs = $g['status'] ?? null;
            if ($gs !== 'active' && ($app['signup_mode'] === 'approval' || $gs === 'suspended')) $btns .= post_button($self, $gs === 'requested' ? '신청 허가' : '사용 허가', $f + ['act' => 'grant_active'], 'btn small primary');
            if ($gs !== 'suspended') $btns .= post_button($self, '사용 정지', $f + ['act' => 'grant_suspend'], 'btn small');
            if ($g) $btns .= post_button($self, $gs === 'requested' ? '신청 거절' : '기록 삭제', $f + ['act' => 'grant_remove'], 'btn small');
            if (is_super($me) && !is_super($acc)) {
                $btns .= (int)($g['is_manager'] ?? 0) === 1
                    ? post_button($self, '책임자 해제', $f + ['act' => 'app_manager_unset'], 'btn small')
                    : post_button($self, '책임자 지정', $f + ['act' => 'app_manager_set'], 'btn small');
            }
        }
        $trs .= '<tr><td>' . h($app['name']) . '<div class="muted small">' . h(MODE_LABELS[$app['signup_mode']]) . (!(int)$app['enabled'] ? ' · 사용 안 함' : '') . '</div></td>'
            . '<td>' . ($g ? h(GRANT_LABELS[$g['status']]) : '-') . '</td><td>' . $state . '</td><td class="btns">' . $btns . '</td></tr>';
    }
    $out .= '<h2>프로그램 사용 허가</h2><p class="sub">세부 역할(교적 등급, 재정 역할, 부서 역할 …)은 각 프로그램에서 정합니다.</p>'
        . '<div class="tbl-wrap"><table class="tbl"><thead><tr><th>프로그램</th><th>허가</th><th>지금</th><th></th></tr></thead><tbody>' . $trs . '</tbody></table></div>';
}

// 계정 관리
if ($canAcc && !$isSelf) {
    $out .= '<h2>계정</h2><div class="actions">'
        . post_button($self, '임시 비밀번호 발급', ['act' => 'temp_password'], 'btn', '임시 비밀번호를 만들면 지금 비밀번호는 쓸 수 없고 모든 로그인이 끝납니다. 만들까요?')
        . ($acc['status'] === 'active'
            ? post_button($self, '계정 정지', ['act' => 'suspend'], 'btn danger', '정지하면 모든 프로그램에서 바로 로그아웃되고 로그인할 수 없습니다. 정지할까요?')
            : post_button($self, '다시 사용', ['act' => 'activate'], 'btn'))
        . '</div>';
}
if (is_super($me)) {
    $out .= '<h2>관리 역할</h2><div class="actions">'
        . (is_super($acc)
            ? post_button($self, '최고관리자 해제', ['act' => 'super_unset'], 'btn', '최고관리자를 해제할까요?')
            : post_button($self, '최고관리자로 지정', ['act' => 'super_set'], 'btn', '최고관리자는 모든 프로그램의 관리 권한을 갖습니다. 지정할까요?'))
        . ((int)$acc['is_account_manager']
            ? post_button($self, '계정 담당 해제', ['act' => 'manager_unset'], 'btn')
            : post_button($self, '계정 담당으로 지정', ['act' => 'manager_set'], 'btn'))
        . '</div><p class="muted small">계정 담당: 교인 확인, 임시 비밀번호 발급, 일반 계정 정지. 최고관리자도 재정의 개인별 헌금처럼 민감한 자료는 그 프로그램에서 역할을 따로 받아야 봅니다.</p>';
}
if ($canAcc) {
    $out .= '<h2>메모</h2><form method="post" action="' . h($self) . '" class="row-form">' . csrf_field() . '<input type="hidden" name="act" value="note">'
        . field('담당자 메모 (본인에게 보이지 않음)', 'note', $acc['note'], 'text', ['maxlength' => 255])
        . '<button class="btn" type="submit">저장</button></form>';
}

render($acc['name'] . ' · 계정', $out, true);
