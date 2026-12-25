<?php
declare(strict_types=1);

// 사이트 설정. 저장하지 않은 값은 아래 기본값을 쓴다.
// level2_hours, level2_idle_minutes 는 각 프로그램의 연결 파일도 읽는다(같은 이름으로).

const AU_SETTING_DEFAULTS = [
    'site_url' => '',               // 메일 링크에 쓰는 사이트 주소 (예: https://example.com). 비우면 처음 관리 화면을 연 주소로 채운다
    'stats_script' => '',           // 방문 기록 스크립트 주소 (선택, 이 사이트 안의 .js 경로. 예: /stats/t.js)
    'site_name' => '',              // 사이트 이름(교회·회사·기관 이름 등). 로그인 화면 맨 위에 보인다.
    'font' => '',                   // 글꼴 (AU_FONTS 의 key). 비우면 기기 글꼴
    'site_kind' => 'church',        // personal 개인 · church 교회 · company 회사 · organization 기관 · other 기타 ("본인 전용" 프로그램은 개인 사이트에서만)
    'privacy_url' => '',            // 개인정보 처리방침 주소 (이 사이트 안의 경로나 https 주소. 예: /privacy). 가입 화면의 동의 칸에 링크로 보인다
    'signup_enabled' => true,       // 본인 가입을 받는가
    'password_min' => 8,            // 비밀번호 최소 길이
    'remember_days' => 30,          // "로그인 유지"를 고른 경우 (보안 수준 1에만 해당)
    'session_idle_hours' => 12,     // 로그인 유지를 고르지 않은 경우, 이 시간 동안 쓰지 않으면 로그아웃
    'level2_hours' => 8,            // 보안 수준 2: 최근 이 시간 안에 비밀번호를 입력했어야 함
    'level2_idle_minutes' => 30,    // 보안 수준 2: 이 시간 동안 쓰지 않으면 비밀번호 재확인
    'mail_driver' => 'off',         // off 메일 안 보냄 · mail 서버 mail() 함수
    'mail_from' => '',              // 보내는 주소 (호스팅에 만든 메일 계정)
    'mail_daily_limit' => 400,      // 하루 발송 한도 (카페24는 500통)
];

function setting(string $k): mixed
{
    $all = settings_all();
    return $all[$k] ?? (AU_SETTING_DEFAULTS[$k] ?? null);
}

function settings_all(bool $reload = false): array
{
    static $cache = null;
    if ($cache !== null && !$reload) return $cache;
    $cache = AU_SETTING_DEFAULTS;
    foreach (rows('SELECT k, v FROM ' . t('settings')) as $r) {
        $cache[$r['k']] = json_decode($r['v'], true);
    }
    return $cache;
}

function set_setting(string $k, mixed $v): void
{
    q('INSERT INTO ' . t('settings') . ' (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, json_encode($v, JSON_UNESCAPED_UNICODE)]);
    settings_all(true);
}

const SITE_KIND_LABELS = ['personal' => '개인', 'church' => '교회', 'company' => '회사', 'organization' => '기관', 'other' => '기타'];

/** 상단 로고 모양 (사이트 종류별). 아이콘 목록에 있는 것만 쓴다. */
const SITE_KIND_ICONS = ['personal' => 'user-round', 'church' => 'church', 'company' => 'layout-grid', 'organization' => 'users-round', 'other' => 'layout-grid'];

/** 소속 사람을 부르는 말 (가입 화면·첫 화면 문구) */
function site_member_word(): string
{
    return setting('site_kind') === 'church' ? '교인' : '구성원';
}

/** 메일 링크에 쓸 사이트 주소로 올바른 값인가 (https 주소만. 내 컴퓨터 시험용 localhost 는 http 도 허용) */
function valid_site_url(string $u): bool
{
    return (bool)preg_match('#^(https://[a-z0-9]([a-z0-9.-]{0,251}[a-z0-9])?(:\d{1,5})?|http://(localhost|127\.0\.0\.1)(:\d{1,5})?)$#i', $u);
}

/** 방문 기록 스크립트로 쓸 수 있는 주소인가 (이 사이트 안의 .js 경로만) */
function valid_stats_script(string $s): bool
{
    return $s === '' || (RajuAuthClient::isSafePath($s) && !str_contains($s, '?') && !str_contains($s, '#') && str_ends_with($s, '.js'));
}

/** 개인정보 처리방침 주소로 쓸 수 있는가 (이 사이트 안의 경로 또는 https 주소) */
function valid_privacy_url(string $s): bool
{
    return $s === '' || RajuAuthClient::isSafePath($s) || (bool)preg_match('#^https://[^\s<>"\']{3,200}$#i', $s);
}

function privacy_url(): string
{
    $s = (string)setting('privacy_url');
    return valid_privacy_url($s) ? $s : '';
}

function stats_script(): string
{
    try {
        $s = au_config() ? (string)setting('stats_script') : '';
    } catch (Throwable) {
        return '';
    }
    return valid_stats_script($s) ? $s : '';
}

function is_personal_site(): bool
{
    return setting('site_kind') === 'personal';
}

function site_name(): string
{
    return (string)setting('site_name');
}

/**
 * 고를 수 있는 글꼴. 모두 상업적으로도 무료로 쓸 수 있는 글꼴(SIL 오픈 폰트 라이선스)이다.
 * css 가 null 이면 내려받지 않는다. 웹폰트는 방문자의 브라우저가 Google Fonts 또는 jsDelivr 에서 받는다.
 * 글꼴 규칙(assets/auth.css 의 html[data-font=…], .ff-…)은 여기 key 와 같은 이름으로 미리 적어 둔다(CSP 때문에 화면에 style 을 쓰지 못한다).
 */
const AU_FONT_SANS = '"Apple SD Gothic Neo", "Malgun Gothic", system-ui, sans-serif';
const AU_FONT_SERIF = '"Nanum Myeongjo", AppleMyungjo, Batang, serif';
const AU_GFONT = 'https://fonts.googleapis.com/css2?family=';
const AU_FONTS = [
    '' => ['name' => '기기 기본 글꼴', 'kind' => '고딕', 'css' => null, 'note' => '내려받지 않아 가장 빠릅니다. 윈도는 맑은 고딕, 아이폰·맥은 애플 고딕으로 보입니다.'],
    'pretendard' => ['name' => 'Pretendard', 'kind' => '고딕', 'note' => '화면용으로 많이 쓰는 깔끔한 고딕',
        'css' => 'https://cdn.jsdelivr.net/gh/orioncactus/pretendard@v1.3.9/dist/web/variable/pretendardvariable-dynamic-subset.min.css'],
    'noto-sans-kr' => ['name' => 'Noto Sans KR (본고딕)', 'kind' => '고딕', 'note' => '구글과 어도비가 만든 표준 고딕', 'css' => AU_GFONT . 'Noto+Sans+KR:wght@400;500;600;700&display=swap'],
    'nanum-gothic' => ['name' => '나눔고딕', 'kind' => '고딕', 'note' => '네이버가 만든 익숙한 고딕', 'css' => AU_GFONT . 'Nanum+Gothic:wght@400;700&display=swap'],
    'ibm-plex-sans-kr' => ['name' => 'IBM Plex Sans KR', 'kind' => '고딕', 'note' => '단정하고 또렷한 고딕', 'css' => AU_GFONT . 'IBM+Plex+Sans+KR:wght@400;500;600;700&display=swap'],
    'gowun-dodum' => ['name' => '고운돋움', 'kind' => '고딕', 'note' => '부드럽고 따뜻한 돋움 (굵기 한 가지)', 'css' => AU_GFONT . 'Gowun+Dodum&display=swap'],
    'noto-serif-kr' => ['name' => 'Noto Serif KR (본명조)', 'kind' => '명조', 'note' => '구글과 어도비가 만든 표준 명조', 'css' => AU_GFONT . 'Noto+Serif+KR:wght@400;500;600;700&display=swap'],
    'nanum-myeongjo' => ['name' => '나눔명조', 'kind' => '명조', 'note' => '네이버가 만든 익숙한 명조', 'css' => AU_GFONT . 'Nanum+Myeongjo:wght@400;700&display=swap'],
    'gowun-batang' => ['name' => '고운바탕', 'kind' => '명조', 'note' => '글이 긴 화면에 어울리는 부드러운 바탕', 'css' => AU_GFONT . 'Gowun+Batang:wght@400;700&display=swap'],
];

/** 지금 고른 글꼴의 key ('' = 기기 기본) */
function site_font(): string
{
    $k = (string)setting('font');
    return isset(AU_FONTS[$k]) ? $k : '';
}

/**
 * 이 화면이 내려받아야 할 글꼴 key 들. 사이트 설정 화면은 모든 글꼴을 미리 보여 주므로 전부.
 * 설치 전·DB 오류일 때는 아무것도 내려받지 않는다.
 */
function fonts_needed(): array
{
    try {
        if (!au_config()) return [];
        $keys = req_path() === '/admin/settings' ? array_keys(AU_FONTS) : [site_font()];
    } catch (Throwable) {
        return [];
    }
    return array_values(array_filter($keys, fn($k) => $k !== '' && AU_FONTS[$k]['css'] !== null));
}

/** 글꼴을 내려받는 곳 (CSP 에 더할 주소) @return array{style: string[], font: string[]} */
function font_sources(): array
{
    $style = [];
    $font = [];
    foreach (fonts_needed() as $k) {
        $host = (string)parse_url((string)AU_FONTS[$k]['css'], PHP_URL_HOST);
        $style[$host] = 'https://' . $host;
        $font[$host === 'fonts.googleapis.com' ? 'fonts.gstatic.com' : $host] = 'https://' . ($host === 'fonts.googleapis.com' ? 'fonts.gstatic.com' : $host);
    }
    return ['style' => array_values($style), 'font' => array_values($font)];
}

/** <head> 에 넣을 글꼴 내려받기 (없으면 빈 글) */
function font_head(): string
{
    $out = '';
    foreach (fonts_needed() as $k) {
        if (str_contains((string)AU_FONTS[$k]['css'], 'fonts.googleapis.com') && !str_contains($out, 'preconnect')) $out .= '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
        $out .= '<link rel="stylesheet" href="' . h((string)AU_FONTS[$k]['css']) . '">';
    }
    return $out;
}
