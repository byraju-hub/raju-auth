<?php
declare(strict_types=1);

// 화면 틀과 작은 도우미. 화면은 서버에서 그린다(로그인 화면은 가볍고 빨라야 함).
// 화면 두 가지: render() = 가운데 카드 하나(로그인·안내), render_app() = 구역을 나눈 화면(첫 화면·내 정보·관리).
// 보안 정책(CSP)이 style="" 속성을 막으므로 모양은 모두 assets/auth.css 의 class 로 정한다.

require_once __DIR__ . '/icons.php';

/** 프로그램 문패: 코드 => [아이콘, 색 class]. 목록에 없는 프로그램은 기본 모양 */
const APP_ICONS = [
    'br' => ['book-open', 'c-teal'],
    'cm' => ['book-user', 'c-blue'],
    'fm' => ['wallet', 'c-green'],
    'dm' => ['users-round', 'c-amber'],
    'sj' => ['newspaper', 'c-plum'],
    'rb' => ['messages-square', 'c-rose'],
    'ovt' => ['newspaper', 'c-plum'],
    'web' => ['book-open', 'c-blue'],
    'health' => ['plus', 'c-rose'],
    'youth' => ['users-round', 'c-teal'],
];

/** 장식용 선 아이콘. 글이 곁에 있으므로 화면 낭독기에는 읽히지 않는다. */
function icon(string $name, string $class = ''): string
{
    return '<svg class="icon' . ($class !== '' ? ' ' . $class : '') . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . (ICONS[$name] ?? '') . '</svg>';
}

function app_icon(string $code, string $class = ''): string
{
    [$name, $color] = APP_ICONS[$code] ?? ['layout-grid', 'c-slate'];
    return '<span class="app-icon ' . $color . ($class !== '' ? ' ' . $class : '') . '">' . icon($name) . '</span>';
}

/** 이름 첫 글자 동그라미 */
function avatar(string $name, string $class = ''): string
{
    return '<span class="avatar' . ($class !== '' ? ' ' . $class : '') . '" aria-hidden="true">' . h(mb_substr(trim($name), 0, 1)) . '</span>';
}

/** 구역 카드. $title 은 보통 글(안에서 이스케이프), $body 는 HTML */
function section_card(string $title, string $iconName, string $body, string $class = ''): string
{
    return '<section class="card' . ($class !== '' ? ' ' . $class : '') . '">'
        . ($title !== '' ? '<h2>' . icon($iconName) . h($title) . '</h2>' : '') . $body . '</section>';
}

function empty_state(string $text, string $iconName = 'inbox'): string
{
    return '<div class="empty">' . icon($iconName) . '<p>' . h($text) . '</p></div>';
}

/** 안내 화면 위의 큰 아이콘 */
function hero_icon(string $name, string $tone = ''): string
{
    return '<span class="hero-icon' . ($tone !== '' ? ' ' . $tone : '') . '">' . icon($name) . '</span>';
}

/** 화면 위에 잠깐 보이는 안내. 주소의 m= 값은 이 목록의 이름표만 받는다(아무 글이나 끼워 넣지 못하게). */
const FLASH = [
    'saved' => ['ok', '저장했습니다.'],
    'password_changed' => ['ok', '비밀번호를 바꿨습니다. 다른 기기의 로그인은 모두 끝났습니다.'],
    'others_out' => ['ok', '다른 기기의 로그인을 모두 끝냈습니다.'],
    'member_requested' => ['ok', '확인을 요청했습니다. 담당자가 확인하면 업무 프로그램 사용을 신청할 수 있습니다.'],
    'grant_requested' => ['ok', '사용을 신청했습니다. 담당자가 확인하면 첫 화면에 나타납니다.'],
    'welcome' => ['ok', '가입을 마쳤습니다. 바로 쓸 수 있는 프로그램이 아래에 있습니다.'],
    'email_sent' => ['ok', '확인 메일을 보냈습니다. 메일의 링크를 30분 안에 눌러 주세요.'],
    'email_verified' => ['ok', '이메일을 확인했습니다.'],
    'logged_out' => ['ok', '로그아웃했습니다. 모든 프로그램에서 로그아웃되었습니다.'],
    'withdrawn' => ['ok', '탈퇴를 신청했습니다. 지금부터 이 계정으로 로그인할 수 없고, 담당자가 확인한 뒤 개인정보를 지웁니다.'],
    'reset_done' => ['ok', '비밀번호를 새로 정했습니다. 새 비밀번호로 로그인해 주세요.'],
];

function flash_html(): string
{
    $m = in_get('m', 30);
    if (!isset(FLASH[$m])) return '';
    [$kind, $text] = FLASH[$m];
    return notice($kind, $text);
}

function notice(string $kind, string $html): string
{
    $role = $kind === 'err' ? ' role="alert"' : ' role="status"';
    $mark = ['ok' => 'circle-check', 'warn' => 'triangle-alert', 'err' => 'circle-alert'][$kind] ?? 'info';
    return '<div class="notice ' . h($kind) . '"' . $role . '>' . icon($mark) . '<div>' . $html . '</div></div>';
}

/** 입력 칸 하나. $attrs 예: ['autocomplete' => 'username', 'required' => true] */
function field(string $label, string $name, string $value = '', string $type = 'text', array $attrs = [], string $hint = ''): string
{
    $id = 'f_' . $name;
    $a = '';
    foreach ($attrs as $k => $v) {
        if ($v === true) $a .= ' ' . h($k);
        elseif ($v !== false && $v !== null) $a .= ' ' . h($k) . '="' . h($v) . '"';
    }
    $hintId = $hint !== '' ? $id . '_hint' : '';
    $lead = ['password' => 'lock-keyhole', 'email' => 'mail', 'tel' => 'phone', 'search' => 'search'][$type]
        ?? ['login_id' => 'at-sign', 'login' => 'at-sign', 'name' => 'user-round', 'aname' => 'user-round', 'site' => 'church', 'site_name' => 'church'][$name] ?? '';
    // 설치 화면의 name·user 는 데이터베이스 정보라 아이콘을 따로 고른다
    if ($label === '데이터베이스 이름') $lead = 'database';
    $input = '<input id="' . $id . '" type="' . h($type) . '" name="' . h($name) . '"' . ($type === 'password' ? '' : ' value="' . h($value) . '"')
        . ($hintId ? ' aria-describedby="' . $hintId . '"' : '') . $a . '>';
    return '<div class="field"><label for="' . $id . '">' . h($label) . '</label>'
        . ($lead !== '' ? '<span class="control">' . icon($lead) . $input . '</span>' : $input)
        . ($hint !== '' ? '<div class="hint" id="' . $hintId . '">' . $hint . '</div>' : '') . '</div>';
}

/** @param array<string, string> $options 값 → 보이는 글 */
function select_field(string $label, string $name, array $options, string $selected, string $hint = ''): string
{
    $o = '';
    foreach ($options as $v => $text) {
        $o .= '<option value="' . h($v) . '"' . ((string)$v === $selected ? ' selected' : '') . '>' . h($text) . '</option>';
    }
    return '<div class="field"><label for="f_' . h($name) . '">' . h($label) . '</label><select id="f_' . h($name) . '" name="' . h($name) . '">' . $o . '</select>'
        . ($hint !== '' ? '<div class="hint">' . $hint . '</div>' : '') . '</div>';
}

function checkbox(string $label, string $name, bool $checked, string $hint = ''): string
{
    return '<div class="field check"><label><input type="checkbox" name="' . h($name) . '" value="1"' . ($checked ? ' checked' : '') . '> ' . h($label) . '</label>'
        . ($hint !== '' ? '<div class="hint">' . $hint . '</div>' : '') . '</div>';
}

const CONSENT_MESSAGE = '가입하려면 개인정보 수집·이용에 동의해 주세요.';

/** 가입할 때 개인정보 수집·이용에 동의했는가. 혼자 쓰는 개인 사이트는 묻지 않는다. */
function consent_ok(): bool
{
    return is_personal_site() || !empty($_POST['agree']);
}

/** 가입 화면의 개인정보 수집·이용 동의 칸 (목적, 항목, 보유 기간, 거부할 권리를 함께 알린다) */
function consent_field(): string
{
    if (is_personal_site()) return '';
    $url = privacy_url();
    return '<div class="field check"><label><input type="checkbox" name="agree" value="1" required' . (!empty($_POST['agree']) ? ' checked' : '') . '> 개인정보 수집·이용에 동의합니다 (필수)</label>'
        . '<div class="hint">목적: 본인 확인, 로그인과 계정 관리. 항목: 이름, 아이디, 비밀번호(암호화해 저장), 적은 경우 휴대전화와 이메일, 저절로 남는 접속 시각·IP 주소·브라우저 종류. 보유 기간: 계정을 지울 때까지(접속 기록은 1년). 내 정보에서 언제든 탈퇴를 신청할 수 있습니다. 동의하지 않을 수 있지만, 그러면 가입할 수 없습니다.'
        . ($url !== '' ? ' <a href="' . h($url) . '" target="_blank" rel="noopener">개인정보 처리방침 보기</a>' : '') . '</div></div>';
}

/** 작은 POST 버튼 (한 줄 양식). $fields 는 숨은 값. */
function post_button(string $action, string $label, array $fields = [], string $class = 'btn', string $confirm = '', string $iconName = ''): string
{
    $hidden = '';
    foreach ($fields as $k => $v) $hidden .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
    return '<form method="post" action="' . h($action) . '" class="inline"' . ($confirm !== '' ? ' data-confirm="' . h($confirm) . '"' : '') . '>'
        . csrf_field() . $hidden . '<button class="' . h($class) . '" type="submit">' . ($iconName !== '' ? icon($iconName) : '') . h($label) . '</button></form>';
}

function fmt_dt(?string $dt): string
{
    if (!$dt) return '';
    return substr($dt, 0, 16);
}

/** 가운데 카드 하나짜리 화면을 그리고 끝낸다. 로그인, 가입, 안내 화면. */
function render(string $title, string $content): never
{
    page_shell($title, '<main class="card solo">' . $content . '</main>', 'narrow');
}

/** 구역을 나눈 화면을 그리고 끝낸다. $side 가 있으면 왼쪽 메뉴를 둔 넓은 관리 화면. */
function render_app(string $title, string $content, string $side = ''): never
{
    page_shell($title, $side !== '' ? '<div class="admin">' . $side . '<main class="page">' . $content . '</main></div>' : '<main class="page">' . $content . '</main>',
        $side !== '' ? 'wide' : 'mid');
}

function page_shell(string $title, string $body, string $size): never
{
    $acc = null;
    try {
        $acc = au_config() ? current_session() : null;
    } catch (Throwable) {
    }
    $site = '';
    try {
        $site = au_config() ? site_name() : '';
    } catch (Throwable) {
    }
    $nav = '';
    if ($acc) {
        $admin = !is_demo($acc) && (can_manage_accounts($acc) || managed_app_codes($acc));
        $path = req_path();
        $link = fn(string $to, string $label, string $iconName, bool $on) => '<a href="' . h(url($to)) . '"' . ($on ? ' aria-current="page"' : '') . '>' . icon($iconName) . '<span>' . $label . '</span></a>';
        $nav = '<nav class="top" aria-label="주 메뉴">' . $link('/', '첫 화면', 'house', $path === '/') . $link('/me', '내 정보', 'user-round', $path === '/me' || $path === '/password')
            . ($admin ? $link('/admin', '관리', 'shield-check', str_starts_with($path, '/admin')) : '')
            . post_button(url('/logout'), '로그아웃', [], 'navbtn', '', 'log-out') . '</nav>';
    }
    $css = au_base() . '/assets/auth.css?v=' . AU_VERSION;
    $js = au_base() . '/assets/auth.js?v=' . AU_VERSION;
    $font = '';
    $kindIcon = 'church';
    try {
        $font = au_config() ? site_font() : '';
        $kindIcon = au_config() ? (SITE_KIND_ICONS[(string)setting('site_kind')] ?? 'church') : 'church';
    } catch (Throwable) {
    }
    $stats = stats_script();
    echo '<!doctype html><html lang="ko"' . ($font !== '' ? ' data-font="' . h($font) . '"' : '') . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex"><meta name="theme-color" content="#2f4a8a"><title>' . h($title) . ($site !== '' ? ' · ' . h($site) : '') . '</title>'
        . font_head() . '<link rel="stylesheet" href="' . h($css) . '"><script src="' . h($js) . '" defer></script>' . ($stats !== '' ? '<script src="' . h($stats) . '" defer></script>' : '') . '</head>'
        . '<body class="' . $size . ($acc ? ' signed' : ' guest') . '"><header class="bar"><div class="bar-in"><a class="home" href="' . h(url('/')) . '"><span class="mark">' . icon($kindIcon) . '</span>'
        . '<span class="names"><span class="site">' . h($site !== '' ? $site : 'raju-auth') . '</span><span class="sub">통합 로그인</span></span></a>' . $nav . '</div></header>'
        . '<div class="wrap">' . $body . '</div></body></html>';
    exit;
}
