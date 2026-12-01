<?php
declare(strict_types=1);

// 화면 틀과 작은 도우미. 화면은 서버에서 그린다(로그인 화면은 가볍고 빨라야 함).

/** 화면 위에 잠깐 보이는 안내. 주소의 m= 값은 이 목록의 이름표만 받는다(아무 글이나 끼워 넣지 못하게). */
const FLASH = [
    'saved' => ['ok', '저장했습니다.'],
    'password_changed' => ['ok', '비밀번호를 바꿨습니다. 다른 기기의 로그인은 모두 끝났습니다.'],
    'others_out' => ['ok', '다른 기기의 로그인을 모두 끝냈습니다.'],
    'member_requested' => ['ok', '교인 확인을 요청했습니다. 담당자가 확인하면 업무 프로그램 사용을 신청할 수 있습니다.'],
    'grant_requested' => ['ok', '사용을 신청했습니다. 담당자가 확인하면 첫 화면에 나타납니다.'],
    'welcome' => ['ok', '가입을 마쳤습니다. 바로 쓸 수 있는 프로그램이 아래에 있습니다.'],
    'email_sent' => ['ok', '확인 메일을 보냈습니다. 메일의 링크를 30분 안에 눌러 주세요.'],
    'email_verified' => ['ok', '이메일을 확인했습니다.'],
    'logged_out' => ['ok', '로그아웃했습니다. 모든 프로그램에서 로그아웃되었습니다.'],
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
    return '<div class="notice ' . h($kind) . '"' . $role . '>' . $html . '</div>';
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
    return '<div class="field"><label for="' . $id . '">' . h($label) . '</label>'
        . '<input id="' . $id . '" type="' . h($type) . '" name="' . h($name) . '"' . ($type === 'password' ? '' : ' value="' . h($value) . '"')
        . ($hintId ? ' aria-describedby="' . $hintId . '"' : '') . $a . '>'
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

/** 작은 POST 버튼 (한 줄 양식). $fields 는 숨은 값. */
function post_button(string $action, string $label, array $fields = [], string $class = 'btn', string $confirm = ''): string
{
    $hidden = '';
    foreach ($fields as $k => $v) $hidden .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
    return '<form method="post" action="' . h($action) . '" class="inline"' . ($confirm !== '' ? ' data-confirm="' . h($confirm) . '"' : '') . '>'
        . csrf_field() . $hidden . '<button class="' . h($class) . '" type="submit">' . h($label) . '</button></form>';
}

function fmt_dt(?string $dt): string
{
    if (!$dt) return '';
    return substr($dt, 0, 16);
}

/** 화면 전체를 그리고 끝낸다. $wide = 관리 화면처럼 넓게. */
function render(string $title, string $content, bool $wide = false): never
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
        $nav = '<nav class="top" aria-label="주 메뉴"><a href="' . h(url('/')) . '">첫 화면</a><a href="' . h(url('/me')) . '">내 정보</a>'
            . ($admin ? '<a href="' . h(url('/admin')) . '">관리</a>' : '')
            . post_button(url('/logout'), '로그아웃', [], 'linkbtn') . '</nav>';
    }
    $css = au_base() . '/assets/auth.css?v=' . AU_VERSION;
    $js = au_base() . '/assets/auth.js?v=' . AU_VERSION;
    echo '<!doctype html><html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>' . h($title) . ($site !== '' ? ' · ' . h($site) : '') . '</title>'
        . '<link rel="stylesheet" href="' . h($css) . '"><script src="' . h($js) . '" defer></script></head><body>'
        . '<div class="wrap' . ($wide ? ' wide' : '') . '"><header class="brand"><a class="home" href="' . h(url('/')) . '"><span class="mark" aria-hidden="true">' . h(mb_substr($site !== '' ? $site : '로그인', 0, 1)) . '</span>'
        . '<span class="names"><span class="site">' . h($site !== '' ? $site : 'raju-auth') . '</span><span class="sub">통합 로그인</span></span></a>' . $nav . '</header>'
        . '<main class="card">' . $content . '</main></div></body></html>';
    exit;
}
