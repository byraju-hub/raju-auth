<?php
declare(strict_types=1);

// 사이트 설정. 저장하지 않은 값은 아래 기본값을 쓴다.
// level2_hours, level2_idle_minutes 는 각 프로그램의 연결 파일도 읽는다(같은 이름으로).

const AU_SETTING_DEFAULTS = [
    'site_name' => '',              // 사이트 이름(교회·회사·기관 이름 등). 로그인 화면 맨 위에 보인다.
    'site_kind' => 'church',        // personal 개인 · church 교회 · company 회사 · organization 기관 · other 기타 ("본인 전용" 프로그램은 개인 사이트에서만)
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

function is_personal_site(): bool
{
    return setting('site_kind') === 'personal';
}

function site_name(): string
{
    return (string)setting('site_name');
}
