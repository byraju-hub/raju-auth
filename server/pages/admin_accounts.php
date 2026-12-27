<?php
declare(strict_types=1);

// 관리 › 계정 목록. 교인 확인 요청과 사용 신청을 먼저 보여 준다.

require __DIR__ . '/_admin.php';

$filter = in_get('f', 20);
$search = in_get('q', 50);
$pageNo = max(1, (int)in_get('p', 6));
$per = 50;

$where = ["a.login_id NOT LIKE '" . DELETED_PREFIX . "%'"]; // 삭제한 계정은 번호만 남아 있으므로 보이지 않는다
$params = [];
$join = '';
switch ($filter) {
    case 'member':
        $where[] = "a.member_status = 'requested'";
        break;
    case 'grant':
        if (!$myApps) break;
        $join = ' JOIN ' . t('grants') . " g ON g.account_id = a.id AND g.status = 'requested' AND g.app_code IN (" . marks($myApps) . ')';
        $params = array_merge($params, $myApps);
        break;
    case 'suspended':
        $where[] = "a.status = 'suspended'";
        break;
    case 'withdrawn':
        $where[] = "a.status = 'withdrawn'";
        break;
    case 'staff':
        $where[] = '(a.is_super = 1 OR a.is_account_manager = 1 OR EXISTS (SELECT 1 FROM ' . t('grants') . " x WHERE x.account_id = a.id AND x.is_manager = 1 AND x.status = 'active'))";
        break;
    default:
        $filter = '';
}
if ($search !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
    if (can_manage_accounts($me)) { // 연락처는 계정을 다루는 사람만 검색할 수 있다
        $where[] = '(a.name LIKE ? OR a.login_id LIKE ? OR a.phone LIKE ? OR a.email LIKE ?)';
        array_push($params, $like, $like, $like, $like);
    } else {
        $where[] = '(a.name LIKE ? OR a.login_id LIKE ?)';
        array_push($params, $like, $like);
    }
}
$sqlWhere = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$total = (int)val('SELECT COUNT(DISTINCT a.id) FROM ' . t('accounts') . ' a' . $join . $sqlWhere, $params);
$list = rows('SELECT DISTINCT a.* FROM ' . t('accounts') . ' a' . $join . $sqlWhere . ' ORDER BY a.created_at DESC, a.id DESC LIMIT ' . $per . ' OFFSET ' . (($pageNo - 1) * $per), $params);

// 이 사람들의 사용 신청 (내가 책임지는 프로그램만)
$requests = [];
if ($list && $myApps) {
    $ids = array_column($list, 'id');
    foreach (rows('SELECT g.account_id, p.name FROM ' . t('grants') . ' g JOIN ' . t('apps') . " p ON p.code = g.app_code WHERE g.status = 'requested' AND g.account_id IN (" . marks($ids) . ') AND g.app_code IN (' . marks($myApps) . ')', array_merge($ids, $myApps)) as $r) {
        $requests[(int)$r['account_id']][] = $r['name'];
    }
}

$counts = [
    'member' => (int)val('SELECT COUNT(*) FROM ' . t('accounts') . " WHERE member_status = 'requested'"),
    'grant' => $myApps ? (int)val('SELECT COUNT(DISTINCT account_id) FROM ' . t('grants') . " WHERE status = 'requested' AND app_code IN (" . marks($myApps) . ')', $myApps) : 0,
    'withdrawn' => (int)val('SELECT COUNT(*) FROM ' . t('accounts') . " WHERE status = 'withdrawn' AND login_id NOT LIKE '" . DELETED_PREFIX . "%'"),
];

$chips = '';
foreach (['' => '전체', 'member' => site_member_word() . ' 확인 요청', 'grant' => '사용 신청', 'staff' => '관리 역할', 'suspended' => '정지', 'withdrawn' => '탈퇴 신청'] as $k => $label) {
    if (($k === 'member' || $k === 'withdrawn') && !can_manage_accounts($me)) continue;
    if ($k === 'grant' && !$myApps) continue;
    $n = $counts[$k] ?? 0;
    $chips .= '<a class="chip" href="' . h(url('/admin/accounts', ['f' => $k, 'q' => $search])) . '"' . ($k === $filter ? ' aria-current="true"' : '') . '>' . h($label) . ($n ? ' <b>' . $n . '</b>' : '') . '</a>';
}

$trs = '';
foreach ($list as $a) {
    $tags = '';
    if ((int)$a['is_super']) $tags .= '<span class="tag strong">최고관리자</span>';
    if ((int)$a['is_account_manager']) $tags .= '<span class="tag">계정 담당</span>';
    if ((int)$a['is_demo']) $tags .= '<span class="tag">체험</span>';
    foreach ($requests[(int)$a['id']] ?? [] as $appName) $tags .= '<span class="tag warn">' . h($appName) . ' 신청</span>';
    $member = $a['member_status'] === 'requested' ? '<span class="tag warn">확인 요청</span>' : h(member_label($a['member_status']));
    $status = $a['status'] === 'active' ? '사용' : '<span class="tag bad">' . h(STATUS_LABELS[$a['status']]) . '</span>';
    $trs .= '<tr><td><span class="who">' . avatar((string)$a['name']) . '<a href="' . h(url('/admin/account', ['id' => $a['id']])) . '">' . h($a['name']) . '</a>' . $tags . '</span></td>'
        . '<td>' . h($a['login_id']) . '</td><td class="opt">' . $member . '</td><td>' . $status . '</td>'
        . '<td class="muted nowrap opt">' . h(substr((string)$a['created_at'], 0, 10)) . '</td><td class="muted nowrap opt">' . h(fmt_dt($a['last_login_at'])) . '</td></tr>';
}

$pages = '';
if ($total > $per) {
    $last = (int)ceil($total / $per);
    if ($pageNo > 1) $pages .= '<a class="btn small" href="' . h(url('/admin/accounts', ['f' => $filter, 'q' => $search, 'p' => $pageNo - 1])) . '">' . icon('arrow-left') . '이전</a>';
    $pages .= '<span class="muted">' . $pageNo . ' / ' . $last . '</span>';
    if ($pageNo < $last) $pages .= '<a class="btn small" href="' . h(url('/admin/accounts', ['f' => $filter, 'q' => $search, 'p' => $pageNo + 1])) . '">다음' . icon('chevron-right') . '</a>';
    $pages = '<div class="actions">' . $pages . '</div>';
}

render_app('계정 관리', '<div class="head"><div class="grow"><h1>계정</h1></div><span class="tag">' . icon('users-round') . $total . '명</span></div>' . flash_html()
    . '<section class="card"><form class="search" method="get" action="' . h(url('/admin/accounts')) . '"><input type="hidden" name="f" value="' . h($filter) . '">'
    . '<label class="sr" for="q">검색</label><span class="control">' . icon('search') . '<input id="q" type="search" name="q" value="' . h($search) . '" placeholder="이름, 아이디, 전화, 이메일"></span><button class="btn" type="submit">찾기</button></form>'
    . '<div class="chips">' . $chips . '</div>'
    . ($trs !== '' ? '<div class="tbl-wrap"><table class="tbl rows"><thead><tr><th>이름</th><th>아이디</th><th class="opt">' . site_member_word() . ' 확인</th><th>상태</th><th class="opt">가입</th><th class="opt">마지막 로그인</th></tr></thead><tbody>' . $trs . '</tbody></table></div>' : empty_state('해당하는 계정이 없습니다.', 'user-x'))
    . $pages . '</section>', admin_tabs($me, 'accounts'));
