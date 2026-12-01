<?php
declare(strict_types=1);

// 관리 › 프로그램 (최고관리자). 각 프로그램이 설치될 때 스스로 등록하고, 여기서는 보안 수준·가입 방식·사용 여부를 정한다.

require __DIR__ . '/_admin.php';
if (!is_super($me)) redirect(url('/admin/accounts'));

$error = '';
if (is_post()) {
    $error = admin_post_error();
    $app = app_by_code(in_post('app', 20));
    if ($error === '' && !$app) $error = '없는 프로그램입니다.';
    if ($error === '') {
        $level = (int)in_post('required_level', 1);
        $mode = in_post('signup_mode', 10);
        $sort = (int)in_post('sort_order', 6);
        if (!isset(LEVEL_LABELS[$level]) || !isset(MODE_LABELS[$mode])) $error = '값을 목록에서 골라 주세요.';
        else {
            q('UPDATE ' . t('apps') . ' SET required_level = ?, signup_mode = ?, enabled = ?, sort_order = ? WHERE code = ?',
                [$level, $mode, empty($_POST['enabled']) ? 0 : 1, $sort, $app['code']]);
            audit('app_update', null, "수준 $level · " . MODE_LABELS[$mode] . (empty($_POST['enabled']) ? ' · 사용 안 함' : ''), $app['code']);
            redirect(url('/admin/apps', ['m' => 'saved']));
        }
    }
}

$cards = '';
foreach (all_apps() as $app) {
    $managers = rows('SELECT a.id, a.name FROM ' . t('grants') . ' g JOIN ' . t('accounts') . " a ON a.id = g.account_id WHERE g.app_code = ? AND g.is_manager = 1 AND g.status = 'active' ORDER BY a.name", [$app['code']]);
    $mlist = $managers ? implode(', ', array_map(fn($m) => '<a href="' . h(url('/admin/account', ['id' => $m['id']])) . '">' . h($m['name']) . '</a>', $managers)) : '<span class="muted">없음 (최고관리자가 관리)</span>';
    $counts = row('SELECT SUM(status = \'active\') AS active, SUM(status = \'requested\') AS requested FROM ' . t('grants') . ' WHERE app_code = ?', [$app['code']]);
    $levelOpts = array_map(fn($l) => $l, LEVEL_LABELS);
    $cards .= '<section class="panel"><h2>' . h($app['name']) . ' <span class="muted mono">' . h($app['code']) . '</span></h2>'
        . '<p class="muted small">주소 ' . h($app['base_path']) . ' · 버전 ' . h($app['app_version'] ?: '-') . ' · 허가 ' . (int)$counts['active'] . '명' . ((int)$counts['requested'] ? ' · 신청 ' . (int)$counts['requested'] . '명' : '') . '</p>'
        . '<p class="small">책임자: ' . $mlist . '</p>'
        . '<form method="post" action="' . h(url('/admin/apps')) . '" class="grid3">' . csrf_field() . '<input type="hidden" name="app" value="' . h($app['code']) . '">'
        . select_field('들어갈 때 보안 수준', 'required_level', array_map('strval', $levelOpts), (string)$app['required_level'])
        . select_field('가입한 사람', 'signup_mode', MODE_LABELS, $app['signup_mode'])
        . field('순서', 'sort_order', (string)$app['sort_order'], 'number', ['min' => 0, 'max' => 9999])
        . checkbox('사용', 'enabled', (bool)$app['enabled'])
        . '<div class="actions"><button class="btn primary" type="submit">저장</button></div></form></section>';
}

render('프로그램', admin_tabs($me, 'apps') . '<h1>프로그램</h1>' . flash_html() . ($error !== '' ? notice('err', h($error)) : '')
    . '<p class="sub">각 프로그램은 설치할 때 이 목록에 스스로 등록됩니다. 보안 수준 1은 30일 로그인 유지를 그대로 쓰고, 2는 최근 ' . (int)setting('level2_hours') . '시간 안에 비밀번호를 입력했어야 하며 ' . (int)setting('level2_idle_minutes') . '분 동안 쓰지 않으면 다시 묻습니다. 3(인증 앱)은 아직 2와 같게 동작합니다.</p>'
    . ($cards !== '' ? $cards : '<p class="muted">아직 등록된 프로그램이 없습니다.</p>'), true);
