<?php
declare(strict_types=1);

// 관리 화면 공통: 보안 수준 2(최근 비밀번호 확인)를 요구하고, 관리할 것이 있는 사람만 들어온다.
//   최고관리자: 모두 · 계정 담당: 계정(교인 확인, 임시 비밀번호, 정지) · 프로그램 책임자: 자기 프로그램의 사용 허가

$me = require_login(2);
if (is_demo($me)) {
    http_response_code(403);
    render('권한 없음', hero_icon('ban', 'warn') . '<h1>체험 계정은 관리 화면을 열 수 없습니다</h1><p><a class="btn" href="' . h(url('/')) . '">' . icon('house') . '첫 화면으로</a></p>');
}
// 메일 링크에 쓸 사이트 주소를 처음 한 번 기억해 둔다 (로그인한 최고관리자가 보는 주소만)
if (is_super($me) && (string)setting('site_url') === '' && ($origin = current_origin()) !== '' && !str_starts_with($origin, 'http://')) set_setting('site_url', $origin);
$myApps = managed_app_codes($me);
if (!can_manage_accounts($me) && !$myApps) {
    http_response_code(403);
    render('권한 없음', hero_icon('ban', 'warn') . '<h1>관리 권한이 없습니다</h1><p><a class="btn" href="' . h(url('/')) . '">' . icon('house') . '첫 화면으로</a></p>');
}

/** 관리 화면의 왼쪽 메뉴 (좁은 화면에서는 위에 가로로) */
function admin_tabs(array $me, string $active): string
{
    $tabs = ['accounts' => ['/admin/accounts', '계정', 'users-round']];
    if (is_super($me)) {
        $tabs['apps'] = ['/admin/apps', '프로그램', 'layout-grid'];
        $tabs['settings'] = ['/admin/settings', '사이트 설정', 'sliders-horizontal'];
    }
    if (can_manage_accounts($me)) $tabs['log'] = ['/admin/log', '기록', 'scroll-text'];
    $out = '<nav class="side" aria-label="관리 메뉴">';
    foreach ($tabs as $k => [$path, $label, $iconName]) {
        $out .= '<a href="' . h(url($path)) . '"' . ($k === $active ? ' aria-current="page"' : '') . '>' . icon($iconName) . $label . '</a>';
    }
    return $out . '</nav>';
}

/** 관리 화면 POST 의 공통 확인. 통과하지 못하면 안내 글을 돌려준다. */
function admin_post_error(): string
{
    return csrf_ok() ? '' : CSRF_MESSAGE;
}
