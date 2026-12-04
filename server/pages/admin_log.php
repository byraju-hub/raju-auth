<?php
declare(strict_types=1);

// 관리 › 기록 (최고관리자, 계정 담당): 로그인, 실패, 승인, 정지, 권한 변경, 비밀번호 초기화

require __DIR__ . '/_admin.php';
if (!can_manage_accounts($me)) redirect(url('/admin/accounts'));

$action = in_get('a', 40);
$target = (int)in_get('id', 10);
$where = [];
$params = [];
if (isset(AU_ACTIONS[$action])) {
    $where[] = 'l.action = ?';
    $params[] = $action;
} else {
    $action = '';
}
if ($target > 0) {
    $where[] = '(l.target_id = ? OR l.actor_id = ?)';
    array_push($params, $target, $target);
}
// 본인 전용 프로그램의 기록은 그 책임자에게만 보인다
$hidden = array_values(array_filter(array_column(rows('SELECT code FROM ' . t('apps') . " WHERE signup_mode = 'private'"), 'code'), fn($c) => !in_array($c, $myApps, true)));
if ($hidden) {
    $where[] = '(l.app_code IS NULL OR l.app_code NOT IN (' . marks($hidden) . '))';
    $params = array_merge($params, $hidden);
}
$list = rows('SELECT l.*, t.name AS target_name, p.name AS app_name FROM ' . t('audit_log') . ' l
    LEFT JOIN ' . t('accounts') . ' t ON t.id = l.target_id LEFT JOIN ' . t('apps') . ' p ON p.code = l.app_code'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY l.id DESC LIMIT 300', $params);

$trs = '';
foreach ($list as $l) {
    $tgt = $l['target_id'] ? '<a href="' . h(url('/admin/account', ['id' => $l['target_id']])) . '">' . h($l['target_name'] ?? ('#' . $l['target_id'])) . '</a>' : '';
    $trs .= '<tr><td class="muted nowrap">' . h(fmt_dt($l['created_at'])) . '</td><td>' . ($l['action'] === 'login_fail' ? '<span class="tag warn">' . h(action_label($l['action'])) . '</span>' : h(action_label($l['action']))) . '</td><td>' . $tgt . '</td>'
        . '<td class="opt">' . h($l['actor_name']) . '</td><td class="opt">' . h($l['app_name'] ?? ($l['app_code'] ?? '')) . '</td><td class="opt">' . h($l['detail']) . '</td><td class="muted nowrap opt">' . h($l['ip']) . '</td></tr>';
}

$opts = ['' => '모든 기록'] + array_map('action_label', array_combine(array_keys(AU_ACTIONS), array_keys(AU_ACTIONS)));
render_app('기록', '<div class="head"><div class="grow"><h1>기록</h1></div><span class="tag">' . icon('history') . '최근 300건</span></div>'
    . '<section class="card"><form class="search" method="get" action="' . h(url('/admin/log')) . '">' . ($target > 0 ? '<input type="hidden" name="id" value="' . $target . '">' : '')
    . '<label class="sr" for="f_a">종류</label><select id="f_a" name="a">' . implode('', array_map(fn($k, $v) => '<option value="' . h($k) . '"' . ($k === $action ? ' selected' : '') . '>' . h($v) . '</option>', array_keys($opts), $opts)) . '</select>'
    . '<button class="btn" type="submit">보기</button>' . ($target > 0 ? ' <a href="' . h(url('/admin/log', ['a' => $action])) . '">모든 계정</a>' : '') . '</form>'
    . ($trs !== '' ? '<div class="tbl-wrap"><table class="tbl rows"><thead><tr><th>때</th><th>무엇</th><th>대상</th><th class="opt">한 사람</th><th class="opt">프로그램</th><th class="opt">내용</th><th class="opt">IP</th></tr></thead><tbody>' . $trs . '</tbody></table></div>' : empty_state('기록이 없습니다.', 'history')) . '</section>', admin_tabs($me, 'log'));
