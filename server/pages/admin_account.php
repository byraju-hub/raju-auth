<?php
declare(strict_types=1);

// 관리 › 계정 한 개: 교인 확인·연결, 임시 비밀번호, 정지, 관리 역할, 프로그램 사용 허가.

require __DIR__ . '/_admin.php';

$id = (int)in_get('id', 10);
$acc = $id > 0 ? account_by_id($id) : null;
if (!$acc) {
    http_response_code(404);
    render_app('없는 계정', section_card('', '', hero_icon('user-x', 'warn') . '<h1>없는 계정입니다</h1><p><a class="btn" href="' . h(url('/admin/accounts')) . '">' . icon('arrow-left') . '목록으로</a></p>'), admin_tabs($me, 'accounts'));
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
        try {
        $error = (function () use ($act, $appCode, $acc, $me, $canAcc, $isSelf, $id, &$tempShown): string {
            if (is_deleted($acc)) return '삭제한 계정은 바꿀 수 없습니다.';
            if (is_demo($acc) && in_array($act, ['temp_password', 'delete', 'suspend', 'super_set', 'manager_set', 'app_manager_set', 'member_verify', 'person_link'], true)) return '체험 계정에는 쓸 수 없습니다.';
            switch ($act) {
                case 'member_verify':
                    if (!$canAcc) return '권한이 없습니다.';
                    $pid = in_post('person_id', 36);
                    if ($e = person_link_error($pid, $id)) return $e;
                    q('UPDATE ' . t('accounts') . " SET member_status = 'verified', member_verified_by = ?, member_verified_at = NOW(), person_id = ? WHERE id = ?",
                        [$me['id'], $pid === '' ? null : $pid, $id]);
                    audit('member_verify', $id, $pid !== '' ? person_audit_label($pid) : '');
                    return '';
                case 'member_unverify':
                    if (!$canAcc) return '권한이 없습니다.';
                    q('UPDATE ' . t('accounts') . " SET member_status = 'none', member_verified_by = NULL, member_verified_at = NULL, person_id = NULL WHERE id = ?", [$id]);
                    audit('member_unverify', $id);
                    return '';
                case 'person_link':
                    if (!$canAcc) return '권한이 없습니다.';
                    $pid = in_post('person_id', 36);
                    if ($e = person_link_error($pid, $id)) return $e;
                    q('UPDATE ' . t('accounts') . ' SET person_id = ? WHERE id = ?', [$pid === '' ? null : $pid, $id]);
                    audit('person_link', $id, $pid === '' ? '연결 해제' : person_audit_label($pid));
                    return '';
                case 'temp_password':
                    if (!$canAcc || $isSelf) return '권한이 없습니다.';
                    // 임시 비밀번호로 로그인하면 그 사람의 권한을 그대로 쓰게 되므로, 프로그램 책임자는 최고관리자만 다룬다
                    if (!is_super($me) && (int)val('SELECT COUNT(*) FROM ' . t('grants') . " WHERE account_id = ? AND is_manager = 1 AND status = 'active'", [$id]) > 0) return '프로그램 책임자의 임시 비밀번호는 최고관리자만 발급할 수 있습니다.';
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
                case 'delete':
                    if (!$canAcc || $isSelf) return '권한이 없습니다.';
                    if ($acc['status'] === 'active') return '사용 중인 계정은 지울 수 없습니다. 먼저 정지해 주세요.';
                    if (!is_super($me) && (int)val('SELECT COUNT(*) FROM ' . t('grants') . ' WHERE account_id = ? AND is_manager = 1', [$id]) > 0) return '프로그램 책임자의 계정은 최고관리자만 지울 수 있습니다.';
                    // 유일한 책임자였던 본인 전용 프로그램은 지우는 최고관리자가 넘겨받는다 (아무도 관리할 수 없는 일이 없게)
                    $take = is_super($me) ? sole_private_apps($id) : [];
                    delete_account($acc);
                    audit('account_delete', $id);
                    foreach ($take as $code) {
                        q('INSERT INTO ' . t('grants') . " (account_id, app_code, status, is_manager, decided_by, decided_at) VALUES (?, ?, 'active', 1, ?, NOW())
                           ON DUPLICATE KEY UPDATE status = 'active', is_manager = 1, decided_by = VALUES(decided_by), decided_at = NOW()", [$me['id'], $code, $me['id']]);
                        audit('app_manager_set', (int)$me['id'], '계정 삭제로 넘겨받음', $code);
                    }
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
                    if ($act === 'grant_active' && $app['signup_mode'] === 'approval' && $acc['member_status'] !== 'verified') return site_member_word() . ' 확인을 마친 계정에만 허가할 수 있습니다.';
                    if ($act === 'grant_suspend' && is_super($acc) && $app['signup_mode'] !== 'private') return '최고관리자는 모든 프로그램에 들어갑니다. 막으려면 먼저 최고관리자를 해제해 주세요.';
                    $g = grant_of($id, $app['code']);
                    if ((int)($g['is_manager'] ?? 0) === 1 && !is_super($me)) return '프로그램 책임자의 허가는 최고관리자만 바꿀 수 있습니다.';
                    if ($act !== 'grant_active' && $app['signup_mode'] === 'private' && (int)($g['is_manager'] ?? 0) === 1 && last_active_manager($app['code'])) return '본인 전용 프로그램의 마지막 책임자는 바꿀 수 없습니다. 아무도 들어갈 수 없게 됩니다.';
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
                    if (!$app || ($app['signup_mode'] === 'private' && !can_manage_app($me, $app['code']))) return '없는 프로그램입니다.';
                    if ($act === 'app_manager_set') {
                        if ($app['signup_mode'] === 'approval' && $acc['member_status'] !== 'verified') return site_member_word() . ' 확인을 마친 계정만 책임자로 정할 수 있습니다.';
                        q('INSERT INTO ' . t('grants') . " (account_id, app_code, status, is_manager, decided_by, decided_at) VALUES (?, ?, 'active', 1, ?, NOW())
                           ON DUPLICATE KEY UPDATE status = 'active', is_manager = 1, decided_by = VALUES(decided_by), decided_at = NOW()", [$id, $app['code'], $me['id']]);
                    } else {
                        if ($app['signup_mode'] === 'private' && last_active_manager($app['code'])) return '본인 전용 프로그램의 마지막 책임자는 해제할 수 없습니다.';
                        q('UPDATE ' . t('grants') . ' SET is_manager = 0, decided_by = ?, decided_at = NOW() WHERE account_id = ? AND app_code = ?', [$me['id'], $id, $app['code']]);
                    }
                    audit($act, $id, '', $app['code']);
                    return '';
            }
            return '알 수 없는 요청입니다.';
        })();
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') throw $e;
            $error = '같은 값이 이미 있어 저장하지 못했습니다. (같은 교인을 두 계정에 연결하려 했을 수 있습니다.)'; // 동시에 같은 연결을 만든 경우 등
        }
    }
    if ($error === '' && $act === 'delete') redirect(url('/admin/accounts', ['m' => 'saved']));
    if ($error === '' && $tempShown === '') redirect($self . '&m=saved');
    $acc = account_by_id($id);
}

// ===== 화면 =====
// 화면 제목에는 이름을 넣지 않는다. 방문 기록 스크립트가 제목을 적어 두기 때문이다.
if (is_deleted($acc)) {
    render_app('계정 상세', section_card('', '', hero_icon('user-x', 'warn') . '<h1>삭제한 계정입니다</h1><p class="sub">개인정보는 지워졌고 번호(' . $id . ')만 남아 있습니다.</p><p><a class="btn" href="' . h(url('/admin/accounts')) . '">' . icon('arrow-left') . '목록으로</a></p>'), admin_tabs($me, 'accounts'));
}
$out = '<a class="back" href="' . h(url('/admin/accounts')) . '">' . icon('arrow-left') . '계정 목록</a>'
    . '<div class="head">' . avatar((string)$acc['name'], 'lg') . '<div class="grow"><h1>' . h($acc['name']) . '</h1><p class="muted">' . h($acc['login_id']) . '</p></div>'
    . '<span class="tag ' . ($acc['status'] === 'active' ? 'ok' : 'bad') . '">' . h(status_label($acc)) . '</span></div>' . flash_html()
    . ($error !== '' ? notice('err', h($error)) : '');

if ($tempShown !== '') {
    $out .= notice('ok', '임시 비밀번호: <b class="mono big">' . h($tempShown) . '</b><br>이 화면을 닫으면 다시 볼 수 없습니다. 본인에게 직접 알려 주세요. ' . TEMP_PASSWORD_DAYS . '일 안에 로그인해야 하고, 로그인하면 바로 새 비밀번호를 정하게 됩니다. 이 계정의 다른 로그인은 모두 끝났습니다.');
}

$facts = [
    '상태' => status_label($acc),
    site_member_word() . ' 확인' => member_label($acc['member_status']) . ($acc['member_verified_at'] ? ' (' . substr((string)$acc['member_verified_at'], 0, 10) . ')' : ''),
    '가입' => fmt_dt($acc['created_at']),
    '마지막 로그인' => fmt_dt($acc['last_login_at']) ?: '-',
];
// 연락처는 계정을 다루는 사람에게만 보인다. (프로그램 책임자는 사용 허가만 정한다)
if (can_manage_accounts($me)) {
    $facts['교적 교인'] = person_text($acc['person_id']); // 생년월일·전화 끝자리가 함께 보이므로 계정을 다루는 사람에게만
    $facts['휴대전화'] = $acc['phone'] ?: '-';
    $facts['이메일'] = $acc['email'] === '' ? '-' : $acc['email'] . ($acc['verified_email'] === $acc['email'] ? ' (확인됨)' : ' (확인 전)');
}
$out .= '<section class="card"><dl class="facts">';
foreach ($facts as $k => $v) $out .= '<div><dt>' . h($k) . '</dt><dd>' . h($v) . '</dd></div>';
$out .= '</dl></section>';
if ((int)$acc['must_change_password']) $out .= notice('info', '임시 비밀번호를 받았고 아직 새 비밀번호를 정하지 않았습니다.');

// 교인 확인: 교적이 같은 DB 에 있으면 이름으로 찾아 고르고, 없으면 교인 번호를 직접 적는다.
if ($canAcc) {
    $verified = $acc['member_status'] === 'verified';
    $act = $verified ? 'person_link' : 'member_verify';
    $out .= '<section class="card"><h2>' . icon('user-check') . site_member_word() . ' 확인</h2>';
    if (!$verified) {
        $out .= $acc['member_status'] === 'requested'
            ? '<p class="sub">' . h(fmt_dt($acc['member_requested_at'])) . '에 확인을 요청했습니다. 본인인지 확인한 뒤 교적의 교인과 연결해 주세요.</p>'
            : '<p class="sub">본인을 확인했으면 ' . site_member_word() . '으로 표시합니다.</p>';
    }
    if (cm_people_available()) {
        $pq = in_get('pq', 30);
        $out .= '<form method="get" action="' . h(url('/admin/account')) . '" class="search"><input type="hidden" name="id" value="' . $id . '">'
            . '<label class="sr" for="pq">교인 이름</label><span class="control">' . icon('search') . '<input id="pq" type="search" name="pq" value="' . h($pq !== '' ? $pq : ($verified ? '' : $acc['name'])) . '" placeholder="교인 이름"></span><button class="btn" type="submit">교적에서 찾기</button></form>';
        if ($pq !== '') {
            $list = cm_search_people($pq);
            $lis = '';
            foreach ($list as $p) {
                $taken = $p['linked_account'] !== null && (int)$p['linked_account'] !== $id;
                $lis .= '<li><span class="grow">' . h(cm_person_label($p)) . ($taken ? ' <span class="tag warn">다른 계정과 연결됨</span>' : '') . '</span>'
                    . ($taken || $p['id'] === $acc['person_id'] ? '' : post_button($self, $verified ? '이 교인으로 연결' : '교인 확인하고 연결', ['act' => $act, 'person_id' => $p['id']], 'btn small primary', '', 'link')) . '</li>';
            }
            $out .= $lis !== '' ? '<ul class="list">' . $lis . '</ul>' : '<p class="muted">교적에서 찾지 못했습니다.</p>';
        }
        if (!$verified) $out .= '<div class="actions">' . post_button($self, '교적과 연결하지 않고 교인 확인', ['act' => 'member_verify', 'person_id' => ''], 'btn', '', 'user-check') . '</div>';
    } else {
        $out .= '<form method="post" action="' . h($self) . '" class="row-form">' . csrf_field() . '<input type="hidden" name="act" value="' . $act . '">'
            . field($verified ? '교적 교인 번호' : '교적 교인 번호 (선택)', 'person_id', (string)($acc['person_id'] ?? ''), 'text', ['maxlength' => 36])
            . '<button class="btn' . ($verified ? '' : ' primary') . '" type="submit">' . icon($verified ? 'save' : 'user-check') . ($verified ? '연결 저장' : '교인 확인') . '</button></form>';
    }
    if ($verified) {
        $out .= '<div class="actions">'
            . ($acc['person_id'] !== null && cm_people_available() ? post_button($self, '교적 연결 해제', ['act' => 'person_link', 'person_id' => ''], 'btn', '', 'unlink') : '')
            . post_button($self, site_member_word() . ' 확인 취소', ['act' => 'member_unverify'], 'btn danger', site_member_word() . ' 확인을 취소하면 담당자 허가가 필요한 프로그램을 쓸 수 없게 됩니다. 취소할까요?', 'user-x') . '</div>';
    }
    $out .= '</section>';
}

// 프로그램 사용 허가
$grants = grants_of($id);
$apps = all_apps();
if ($apps) {
    $lis = '';
    foreach ($apps as $app) {
        if ($app['signup_mode'] === 'private' && !can_manage_app($me, $app['code'])) continue; // 남의 본인 전용은 보이지 않음
        $g = $grants[$app['code']] ?? null;
        $a = app_access($acc, $app, $g);
        [$kind, $mark, $text] = $a['allowed'] ? ['ok', 'check', '사용 가능'] : match ($a['reason']) {
            'app_disabled' => ['', 'ban', '프로그램 사용 안 함'],
            'grant_suspended' => ['bad', 'ban', '사용 정지'],
            'grant_requested' => ['warn', 'clock', '신청 확인 중'],
            'member_unverified' => ['', 'lock-keyhole', site_member_word() . ' 확인 필요'],
            'account_inactive' => ['bad', 'ban', '계정 사용 불가'],
            'private_app' => ['', 'lock-keyhole', '허가 없음'],
            default => ['', 'x', '허가 없음'],
        };
        $state = '<span class="tag ' . $kind . '">' . icon($mark) . $text . '</span>';
        if ($a['manager']) $state .= ' <span class="tag strong">' . icon('shield-check') . '책임자</span>';
        $btns = '';
        if (can_manage_app($me, $app['code']) && !$isSelf) {
            $f = ['app' => $app['code']];
            $gs = $g['status'] ?? null;
            $always = is_super($acc) && $app['signup_mode'] !== 'private'; // 최고관리자는 허가와 상관없이 들어간다
            if (!$always && $gs !== 'active' && ($app['signup_mode'] !== 'open' || $gs === 'suspended')) $btns .= post_button($self, $gs === 'requested' ? '신청 허가' : '사용 허가', $f + ['act' => 'grant_active'], 'btn small primary', '', 'check');
            if (!$always && $gs !== 'suspended') $btns .= post_button($self, '사용 정지', $f + ['act' => 'grant_suspend'], 'btn small', '', 'ban');
            if ($g) $btns .= post_button($self, $gs === 'requested' ? '신청 거절' : '기록 삭제', $f + ['act' => 'grant_remove'], 'btn small', '', $gs === 'requested' ? 'x' : 'trash-2');
            if (is_super($me) && !is_super($acc)) {
                $btns .= (int)($g['is_manager'] ?? 0) === 1
                    ? post_button($self, '책임자 해제', $f + ['act' => 'app_manager_unset'], 'btn small', '', 'user-x')
                    : post_button($self, '책임자 지정', $f + ['act' => 'app_manager_set'], 'btn small', '', 'shield-check');
            }
        }
        $lis .= '<li>' . app_icon($app['code']) . '<span class="grow"><span><b>' . h($app['name']) . '</b> ' . $state . '</span>'
            . '<span class="muted small">' . h(MODE_LABELS[$app['signup_mode']]) . ($g ? ' · 허가 기록: ' . h(GRANT_LABELS[$g['status']]) : '') . (!(int)$app['enabled'] ? ' · 사용 안 함' : '') . '</span></span>'
            . ($btns !== '' ? '<span class="btns">' . $btns . '</span>' : '') . '</li>';
    }
    $out .= section_card('프로그램 사용 허가', 'layout-grid', '<p class="muted small">세부 역할(교적 등급, 재정 역할, 부서 역할 …)은 각 프로그램에서 정합니다.</p><ul class="list grants">' . $lis . '</ul>');
}

// 계정 관리
if ($canAcc && !$isSelf && !is_demo($acc)) {
    $out .= section_card('계정', 'user-round', '<div class="btns-left">'
        . post_button($self, '임시 비밀번호 발급', ['act' => 'temp_password'], 'btn', '임시 비밀번호를 만들면 지금 비밀번호는 쓸 수 없고 모든 로그인이 끝납니다. 만들까요?', 'key-round') . ' '
        . ($acc['status'] === 'active'
            ? post_button($self, '계정 정지', ['act' => 'suspend'], 'btn danger', '정지하면 모든 프로그램에서 바로 로그아웃되고 로그인할 수 없습니다. 정지할까요?', 'ban')
            : post_button($self, '다시 사용', ['act' => 'activate'], 'btn', '', 'rotate-ccw') . ' '
                . post_button($self, '계정 삭제', ['act' => 'delete'], 'btn danger', '이름, 아이디, 연락처, 사용 허가, 접속 기록을 지웁니다. 되돌릴 수 없습니다. 각 프로그램에 남은 글과 업무 기록은 지워지지 않습니다.' . (is_super($me) && sole_private_apps($id) ? ' 이 사람이 유일한 책임자인 본인 전용 프로그램은 내가 넘겨받습니다.' : '') . ' 지울까요?', 'trash-2'))
        . '</div>' . ($acc['status'] === 'withdrawn' ? '<p class="muted small">본인이 탈퇴를 신청했습니다. 확인한 뒤 계정을 삭제해 주세요.</p>' : ''));
}
if (is_super($me) && !is_demo($acc)) {
    $out .= section_card('관리 역할', 'shield-check', '<p class="muted small">계정 담당: ' . site_member_word() . ' 확인, 임시 비밀번호 발급, 일반 계정 정지. 최고관리자도 재정의 개인별 헌금처럼 민감한 자료는 그 프로그램에서 역할을 따로 받아야 봅니다.</p><div>'
        . (is_super($acc)
            ? post_button($self, '최고관리자 해제', ['act' => 'super_unset'], 'btn', '최고관리자를 해제할까요?', 'user-x')
            : post_button($self, '최고관리자로 지정', ['act' => 'super_set'], 'btn', '최고관리자는 모든 프로그램의 관리 권한을 갖습니다. 지정할까요?', 'shield-check')) . ' '
        . ((int)$acc['is_account_manager']
            ? post_button($self, '계정 담당 해제', ['act' => 'manager_unset'], 'btn', '', 'user-x')
            : post_button($self, '계정 담당으로 지정', ['act' => 'manager_set'], 'btn', '', 'user-check'))
        . '</div>');
}
if ($canAcc) {
    $out .= section_card('메모', 'scroll-text', '<form method="post" action="' . h($self) . '" class="row-form">' . csrf_field() . '<input type="hidden" name="act" value="note">'
        . field('담당자 메모 (본인에게 보이지 않음)', 'note', $acc['note'], 'text', ['maxlength' => 255])
        . '<button class="btn" type="submit">' . icon('save') . '저장</button></form>');
}

render_app('계정 상세', $out, admin_tabs($me, 'accounts'));

/** 교인 번호가 올바른가, 다른 계정과 이미 연결되지 않았는가. 문제가 없으면 빈 글. */
function person_link_error(string $pid, int $accountId): string
{
    if ($pid === '') return '';
    if (!preg_match('/^[A-Za-z0-9-]{1,36}$/', $pid)) return '교인 번호가 올바르지 않습니다.';
    if (cm_people_available() && !cm_person($pid)) return '교적에서 그 교인을 찾지 못했습니다.';
    if (val('SELECT id FROM ' . t('accounts') . ' WHERE person_id = ? AND id <> ?', [$pid, $accountId])) return '그 교인은 이미 다른 계정과 연결되어 있습니다.';
    return '';
}

function person_text(?string $pid): string
{
    if ($pid === null || $pid === '') return '연결 안 됨';
    $p = cm_person($pid);
    return $p ? cm_person_label($p) : $pid;
}

function person_audit_label(string $pid): string
{
    $p = cm_person($pid);
    return $p ? '교인 ' . $p['name'] : "교인 번호 $pid";
}
