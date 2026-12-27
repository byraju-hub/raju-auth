<?php
declare(strict_types=1);

// 관리 › 프로그램 (최고관리자). 각 프로그램이 설치될 때 스스로 등록하고, 여기서는 보안 수준·가입 방식·사용 여부를 정한다.

require __DIR__ . '/_admin.php';
if (!is_super($me)) redirect(url('/admin/accounts'));

$error = '';
$newInvite = '';
if (is_post()) {
    $error = admin_post_error();
    $app = app_by_code(in_post('app', 20));
    $act = in_post('act', 20);
    if ($error === '' && (!$app || ($app['signup_mode'] === 'private' && !can_manage_app($me, $app['code'])))) $error = '없는 프로그램입니다.';
    if ($error === '' && $act === 'invite_create' && $app['signup_mode'] === 'private') $error = '본인 전용 프로그램은 초대 링크를 만들 수 없습니다.';
    if ($error === '' && $act === 'invite_create' && !(int)$app['enabled']) $error = '사용을 꺼 둔 프로그램은 초대 링크를 만들 수 없습니다. 먼저 사용을 켜 주세요.';
    if ($error === '' && $act === 'invite_create') {
        $ra = new RajuAuthClient(db(), ['app' => $app['code'], 'prefix' => au_prefix(), 'auth_url' => au_base()]);
        $inv = $ra->createInvite((int)$me['id'], [], (int)in_post('days', 3) ?: 7, (int)in_post('max_uses', 4) ?: 1, in_post('note', 100));
        audit('invite_create', null, in_post('note', 100), $app['code']);
        $newInvite = '<b>' . h($app['name']) . '</b> 초대 링크입니다. 지금만 보이니 복사해서 보내 주세요.<br><span class="mono">' . h(absolute_url($inv['url'])) . '</span>';
    } elseif ($error === '' && $act === 'invite_revoke') {
        $ra = new RajuAuthClient(db(), ['app' => $app['code'], 'prefix' => au_prefix(), 'auth_url' => au_base()]);
        if ($ra->revokeInvite((int)in_post('invite', 10))) audit('invite_revoke', null, '', $app['code']);
        redirect(url('/admin/apps', ['m' => 'saved']));
    } elseif ($error === '') {
        $level = (int)in_post('required_level', 1);
        $mode = in_post('signup_mode', 10);
        $sort = (int)in_post('sort_order', 6);
        if (!isset(LEVEL_LABELS[$level]) || !isset(MODE_LABELS[$mode])) $error = '값을 목록에서 골라 주세요.';
        elseif ($mode === 'private' && !is_personal_site()) $error = '본인 전용은 개인 사이트에서만 정할 수 있습니다. 사이트 설정의 사이트 종류를 확인해 주세요.';
        else {
            q('UPDATE ' . t('apps') . ' SET required_level = ?, signup_mode = ?, enabled = ?, sort_order = ? WHERE code = ?',
                [$level, $mode, empty($_POST['enabled']) ? 0 : 1, $sort, $app['code']]);
            // 본인 전용으로 바꾸면 바꾼 사람이 책임자가 된다. (아무도 못 들어가는 일이 없게)
            if ($mode === 'private' && $app['signup_mode'] !== 'private') {
                // 이름 그대로 "본인 전용"이 되도록, 다른 사람의 사용 허가는 정지한다 (기록은 남는다)
                $cut = q('UPDATE ' . t('grants') . " SET status = 'suspended', is_manager = 0 WHERE app_code = ? AND account_id <> ? AND status IN ('active', 'requested')", [$app['code'], $me['id']])->rowCount();
                if ($cut > 0) audit('app_update', null, "본인 전용으로 바꾸며 다른 사람의 허가 {$cut}건 정지", $app['code']);
                q('INSERT INTO ' . t('grants') . " (account_id, app_code, status, is_manager, decided_by, decided_at) VALUES (?, ?, 'active', 1, ?, NOW())
                   ON DUPLICATE KEY UPDATE status = 'active', is_manager = 1, decided_by = VALUES(decided_by), decided_at = NOW()", [$me['id'], $app['code'], $me['id']]);
            }
            audit('app_update', null, "수준 $level · " . MODE_LABELS[$mode] . (empty($_POST['enabled']) ? ' · 사용 안 함' : ''), $app['code']);
            redirect(url('/admin/apps', ['m' => 'saved']));
        }
    }
}

$cards = '';
foreach (all_apps() as $app) {
    if ($app['signup_mode'] === 'private' && !can_manage_app($me, $app['code'])) continue;
    $managers = rows('SELECT a.id, a.name FROM ' . t('grants') . ' g JOIN ' . t('accounts') . " a ON a.id = g.account_id WHERE g.app_code = ? AND g.is_manager = 1 AND g.status = 'active' ORDER BY a.name", [$app['code']]);
    $mlist = $managers ? implode(', ', array_map(fn($m) => '<a href="' . h(url('/admin/account', ['id' => $m['id']])) . '">' . h($m['name']) . '</a>', $managers)) : '<span class="muted">없음 (최고관리자가 관리)</span>';
    $counts = row('SELECT SUM(status = \'active\') AS active, SUM(status = \'requested\') AS requested FROM ' . t('grants') . ' WHERE app_code = ?', [$app['code']]);
    $levelOpts = array_map(fn($l) => $l, LEVEL_LABELS);
    $cards .= '<section class="card"><div class="app-head">' . app_icon($app['code'], 'lg') . '<div class="grow"><h2>' . h($app['name']) . ' <span class="tag mono">' . h($app['code']) . '</span>' . ((int)$app['enabled'] ? '' : ' <span class="tag bad">사용 안 함</span>') . '</h2>'
        . '<p class="muted small">주소 ' . h($app['base_path']) . ' · 버전 ' . h($app['app_version'] ?: '-') . ' · 허가 ' . (int)$counts['active'] . '명' . ((int)$counts['requested'] ? ' · 신청 ' . (int)$counts['requested'] . '명' : '') . '</p>'
        . '<p class="small">책임자: ' . $mlist . '</p></div></div>'
        . '<form method="post" action="' . h(url('/admin/apps')) . '" class="grid3">' . csrf_field() . '<input type="hidden" name="app" value="' . h($app['code']) . '">'
        . select_field('들어갈 때 보안 수준', 'required_level', array_map('strval', $levelOpts), (string)$app['required_level'])
        . select_field('가입한 사람', 'signup_mode', is_personal_site() ? MODE_LABELS : array_diff_key(MODE_LABELS, ['private' => 1]), $app['signup_mode'])
        . field('순서', 'sort_order', (string)$app['sort_order'], 'number', ['min' => 0, 'max' => 9999])
        . '<div class="foot">' . checkbox('사용', 'enabled', (bool)$app['enabled']) . '<button class="btn primary" type="submit">' . icon('save') . '저장</button></div></form>'
        . ($app['signup_mode'] === 'private' || !(int)$app['enabled'] ? '' : invites_html($app)) . '</section>';
}

render_app('프로그램', '<div class="head"><div class="grow"><h1>프로그램</h1></div></div>' . flash_html() . ($error !== '' ? notice('err', h($error)) : '') . ($newInvite !== '' ? notice('ok', $newInvite) : '')
    . notice('info', '각 프로그램은 설치할 때 이 목록에 스스로 등록됩니다. 보안 수준 1은 30일 로그인 유지를 그대로 쓰고, 2는 최근 ' . (int)setting('level2_hours') . '시간 안에 비밀번호를 입력했어야 하며 ' . (int)setting('level2_idle_minutes') . '분 동안 쓰지 않으면 다시 묻습니다. 3(인증 앱)은 아직 2와 같게 동작합니다.' . (is_personal_site() ? ' 본인 전용은 사용 허가를 받은 계정만 들어가고 다른 최고관리자에게도 보이지 않습니다. 본인 전용으로 바꾸면 바꾼 사람이 책임자가 되고, 이미 허가받은 다른 사람의 사용은 정지됩니다.' : ''))
    . ($cards !== '' ? $cards : section_card('', '', empty_state('아직 등록된 프로그램이 없습니다.', 'layout-grid'))), admin_tabs($me, 'apps'));

/** 이 프로그램의 쓸 수 있는 초대와 새 초대 만들기 */
function invites_html(array $app): string
{
    $ra = new RajuAuthClient(db(), ['app' => $app['code'], 'prefix' => au_prefix(), 'auth_url' => au_base()]);
    $lis = '';
    $names = [];
    foreach ($ra->invites() as $i) {
        $names[$i['created_by']] ??= $i['created_by'] ? (string)val('SELECT name FROM ' . t('accounts') . ' WHERE id = ?', [$i['created_by']]) : '';
        $what = $i['note'] !== '' ? $i['note'] : ($i['payload'] ? '프로그램에서 만든 초대' : '초대');
        $lis .= '<li><span class="grow">' . h($what) . '<span class="muted small">' . h($names[$i['created_by']]) . ' · ' . h(substr((string)$i['expires_at'], 0, 10)) . '까지 · ' . $i['used_count'] . '/' . $i['max_uses'] . '</span></span>'
            . post_button(url('/admin/apps'), '거두기', ['act' => 'invite_revoke', 'app' => $app['code'], 'invite' => (string)$i['id']], 'btn small', '', 'x') . '</li>';
    }
    $n = substr_count($lis, '<li>');
    return '<details class="more"' . ($n ? ' open' : '') . '><summary>' . icon('link') . '초대 링크' . ($n ? ' <span class="tag">' . $n . '</span>' : '') . icon('chevron-right') . '</summary><p class="muted small">링크로 가입하거나 수락하면 교인 확인과 이 프로그램의 사용 허가가 함께 됩니다.</p>'
        . ($lis !== '' ? '<ul class="list">' . $lis . '</ul>' : '')
        . '<form method="post" action="' . h(url('/admin/apps')) . '" class="row-form">' . csrf_field() . '<input type="hidden" name="act" value="invite_create"><input type="hidden" name="app" value="' . h($app['code']) . '">'
        . field('메모', 'note', '', 'text', ['maxlength' => 100, 'placeholder' => '예: 재정부 새 위원'], '초대받는 사람에게도 보입니다.') . field('기간(일)', 'days', '7', 'number', ['min' => 1, 'max' => 90])
        . field('쓸 수 있는 횟수', 'max_uses', '1', 'number', ['min' => 1, 'max' => 500]) . '<button class="btn" type="submit">' . icon('plus') . '초대 링크 만들기</button></form></details>';
}
