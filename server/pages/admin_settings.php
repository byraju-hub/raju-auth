<?php
declare(strict_types=1);

// 관리 › 사이트 설정 (최고관리자)

require __DIR__ . '/_admin.php';
if (!is_super($me)) redirect(url('/admin/accounts'));

/** 숫자 설정: 이름 => [보이는 이름, 최소, 최대, 단위] */
const NUMBER_SETTINGS = [
    'password_min' => ['비밀번호 최소 길이', 8, 64, '자'],
    'remember_days' => ['로그인 유지 기간 (보안 수준 1)', 1, 90, '일'],
    'session_idle_hours' => ['로그인 유지를 고르지 않았을 때, 쓰지 않으면 로그아웃', 1, 72, '시간'],
    'level2_hours' => ['보안 수준 2: 비밀번호를 다시 묻는 간격', 1, 24, '시간'],
    'level2_idle_minutes' => ['보안 수준 2: 쓰지 않으면 다시 묻기', 5, 240, '분'],
    'mail_daily_limit' => ['하루 메일 한도', 1, 5000, '통'],
];

$error = '';
$info = '';
$typed = [];
if (is_post()) {
    $error = admin_post_error();
    $act = in_post('act', 20);
    if ($error === '' && $act === 'save') {
        $vals = [
            'site_name' => in_post('site_name', 50),
            'site_url' => rtrim(in_post('site_url', 200), '/'),
            'stats_script' => in_post('stats_script', 200),
            'privacy_url' => in_post('privacy_url', 200),
            'signup_enabled' => !empty($_POST['signup_enabled']),
            'mail_driver' => in_post('mail_driver', 10) === 'mail' ? 'mail' : 'off',
            'mail_from' => in_post('mail_from', 190),
            'cm_prefix' => in_post('cm_prefix', 16) ?: 'cm_',
        ];
        $font = in_post('font', 40);
        if (isset(AU_FONTS[$font])) $vals['font'] = $font;
        $kind = in_post('site_kind', 20);
        if (isset(SITE_KIND_LABELS[$kind])) $vals['site_kind'] = $kind;
        // 본인 전용 프로그램이 남아 있으면 교회로 바꾸지 않는다 (이름은 책임자가 아니면 알 수 없으므로 적지 않는다)
        if (isset($vals['site_kind']) && $vals['site_kind'] !== 'personal' && is_personal_site() && (int)val('SELECT COUNT(*) FROM ' . t('apps') . " WHERE signup_mode = 'private'") > 0) {
            $error = '본인 전용 프로그램이 있어 개인이 아닌 사이트로 바꿀 수 없습니다. 먼저 그 책임자가 프로그램의 가입 방식을 바꿔야 합니다.';
        }
        if ($error === '' && $vals['site_url'] !== '' && !valid_site_url($vals['site_url'])) $error = '사이트 주소는 https:// 로 시작하는 주소만 쓸 수 있습니다. 예: https://example.com';
        if ($error === '' && !valid_stats_script($vals['stats_script'])) $error = '방문 기록 스크립트는 이 사이트 안의 .js 경로만 쓸 수 있습니다. 예: /stats/t.js';
        if ($error === '' && !valid_privacy_url($vals['privacy_url'])) $error = '개인정보 처리방침 주소는 이 사이트 안의 경로(예: /privacy)나 https:// 로 시작하는 주소만 쓸 수 있습니다.';
        if ($error === '' && !valid_prefix($vals['cm_prefix'])) $error = '교적 표 앞글자는 영문 소문자로 시작하고 밑줄(_)로 끝나게 써 주세요.';
        foreach ($error === '' ? NUMBER_SETTINGS : [] as $k => [$label, $min, $max]) {
            $v = (int)in_post($k, 6);
            if ($v < $min || $v > $max) {
                $error = "{$label}: {$min}에서 {$max} 사이로 적어 주세요.";
                break;
            }
            $vals[$k] = $v;
        }
        if ($error === '' && $vals['mail_driver'] !== 'off' && !filter_var($vals['mail_from'], FILTER_VALIDATE_EMAIL)) $error = '메일을 켜려면 보내는 주소를 적어 주세요.';
        if ($error === '') {
            foreach ($vals as $k => $v) set_setting($k, $v);
            audit('settings_update');
            redirect(url('/admin/settings', ['m' => 'saved']));
        }
        // 저장하지 못했으면 적은 값을 그대로 다시 보여 준다
        $typed = $vals;
        foreach (array_keys(NUMBER_SETTINGS) as $k) $typed[$k] = in_post($k, 6);
    } elseif ($error === '' && ($act === 'demo_on' || $act === 'demo_off')) {
        if ($act === 'demo_on' && !is_personal_site() && empty($_POST['demo_confirm'])) $error = '체험 계정은 교적·부서처럼 이 사이트의 실제 자료도 보게 됩니다. 체험 계정 구역의 확인 칸을 고른 뒤 켜 주세요.';
        else $error = set_demo_account($act === 'demo_on');
        if ($error === '') {
            audit($act);
            redirect(url('/admin/settings', ['m' => 'saved']));
        }
    } elseif ($error === '' && $act === 'test_mail') {
        $to = in_post('to', 190);
        if (!mail_enabled()) $error = '메일이 꺼져 있습니다. 먼저 켜고 저장해 주세요.';
        elseif (!filter_var($to, FILTER_VALIDATE_EMAIL)) $error = '받는 주소를 확인해 주세요.';
        elseif (send_mail($to, '[' . (site_name() ?: 'raju-auth') . '] 시험 메일', "raju-auth 시험 메일입니다.\n받은편지함에 도착했는지, 스팸함으로 가지 않았는지 확인해 주세요.")) $info = '서버가 메일을 받아들였습니다. 받은편지함과 스팸함을 확인해 주세요.';
        else $error = '서버가 메일을 보내지 못했습니다.';
    }
}

$s = array_merge(settings_all(), $typed);
$nums = '';
foreach (NUMBER_SETTINGS as $k => [$label, $min, $max, $unit]) {
    $nums .= field($label . " ({$unit})", $k, (string)$s[$k], 'number', ['min' => $min, 'max' => $max, 'required' => true]);
}

$fontRows = '';
foreach (AU_FONTS as $k => $f) {
    $cls = $k === '' ? '' : ' ff-' . $k;
    $fontRows .= '<label class="fontrow"><input type="radio" name="font" value="' . h($k) . '"' . ($k === (string)$s['font'] ? ' checked' : '') . '>'
        . '<span class="fname"><span class="fn' . $cls . '">' . h($f['name']) . '</span><span class="tag">' . h($f['kind']) . '</span></span>'
        . '<span class="fsample' . $cls . '">성탄 예배 안내와 12월 행사 사진<small>' . h($f['note']) . '</small></span></label>';
}
render_app('사이트 설정', '<div class="head"><div class="grow"><h1>사이트 설정</h1></div></div>' . flash_html()
    . ($error !== '' ? notice('err', h($error)) : '') . ($info !== '' ? notice('ok', h($info)) : '')
    . '<form method="post" action="' . h(url('/admin/settings')) . '" class="stack">' . csrf_field() . '<input type="hidden" name="act" value="save">'
    . section_card('사이트와 가입', 'church', '<div class="measure">' . select_field('사이트 종류', 'site_kind', SITE_KIND_LABELS, (string)$s['site_kind'], '개인, 교회, 회사, 기관, 기타 중에서 고릅니다. 개인 사이트에서만 프로그램을 "본인 전용"으로 정할 수 있습니다.')
        . field('사이트 이름', 'site_name', (string)$s['site_name'], 'text', ['maxlength' => 50, 'placeholder' => '예: 은혜교회, 라주 연구소'], '로그인 화면 맨 위와 메일 제목에 보입니다. 비워 두면 이름 없이 보입니다.')
        . field('사이트 주소', 'site_url', (string)$s['site_url'], 'url', ['maxlength' => 200, 'placeholder' => 'https://example.com'], '메일 속 링크(비밀번호 재설정, 이메일 확인)에 쓰입니다. 이 값이 없으면 메일을 보내지 않습니다. 처음 관리 화면을 열 때 지금 주소로 채워집니다.')
        . field('개인정보 처리방침 주소', 'privacy_url', (string)$s['privacy_url'], 'text', ['maxlength' => 200, 'placeholder' => '/privacy'], '가입 화면의 개인정보 동의 칸에 링크로 보입니다. 비워 두면 링크 없이 동의만 받습니다.')
        . checkbox('본인 가입 받기', 'signup_enabled', (bool)$s['signup_enabled'], '끄면 새 계정은 만들 수 없습니다.') . '</div>')
    . section_card('글꼴', 'type', '<p class="muted small">이 화면(로그인·관리)의 글꼴입니다. 모두 교회·상업용으로도 무료인 글꼴(SIL 오픈 폰트 라이선스)입니다. 웹폰트를 고르면 방문자의 브라우저가 Google Fonts 또는 jsDelivr 에서 글꼴을 한 번 내려받습니다. 외부 접속이 싫으면 "기기 기본 글꼴"을 쓰세요.</p><div class="fontlist">' . $fontRows . '</div>')
    . section_card('로그인과 보안 수준', 'lock-keyhole', '<div class="grid2">' . $nums . '</div>')
    . section_card('방문 기록', 'history', '<div class="measure">' . field('방문 기록 스크립트 (선택)', 'stats_script', (string)$s['stats_script'], 'text', ['maxlength' => 200, 'placeholder' => '/stats/t.js'],
        '이 사이트에 방문 통계 스크립트가 있을 때 그 .js 주소를 적으면 로그인·관리 화면에서도 방문이 기록됩니다. 비워 두면 아무것도 불러오지 않습니다. 켜면 화면이 같은 사이트로 기록을 보낼 수 있게 허용됩니다.') . '</div>')
    . section_card('교적 연결', 'book-user', '<div class="measure">' . field('교적 표 앞글자', 'cm_prefix', (string)($s['cm_prefix'] ?? 'cm_'), 'text', ['maxlength' => 16],
        cm_people_available(null, (string)($s['cm_prefix'] ?? 'cm_')) ? '같은 데이터베이스에서 교적을 찾았습니다. 교인 확인 때 교인을 이름으로 찾아 연결합니다.' : '이 앞글자로 교적을 찾지 못했습니다. 교적이 없으면 교인 번호를 직접 적습니다.') . '</div>')
    . section_card('메일', 'mail', '<div class="measure">' . select_field('메일 보내기', 'mail_driver', ['off' => '보내지 않음 (비밀번호 분실은 담당자 발급)', 'mail' => '이 서버에서 보냄 (PHP mail)'], (string)$s['mail_driver'],
        '교회 도메인과 메일 계정, SPF 설정을 마친 뒤 시험 메일이 받은편지함에 도착할 때 켜 주세요. 켜면 이메일 확인과 재설정 화면이 나타납니다.')
        . field('보내는 주소', 'mail_from', (string)$s['mail_from'], 'email', ['maxlength' => 190], '호스팅에 만든 메일 계정 주소') . '</div>')
    . '<div class="save"><button class="btn primary" type="submit">' . icon('save') . '저장</button></div></form>'
    . (mail_enabled() ? section_card('시험 메일', 'send', '<form method="post" action="' . h(url('/admin/settings')) . '" class="row-form measure">' . csrf_field() . '<input type="hidden" name="act" value="test_mail">'
        . field('받는 주소', 'to', '', 'email', ['required' => true]) . '<button class="btn" type="submit">' . icon('send') . '보내기</button></form>') : '')
    . section_card('체험 계정', 'user-round', '<p class="muted small">데모 사이트용입니다. 아이디 <b>' . DEMO_LOGIN . '</b>, 비밀번호 <b>' . DEMO_PASSWORD . '</b>로 누구나 들어와 모든 프로그램을 구경합니다. 바꾼 내용은 저장되지 않고 통합 로그인 관리 화면은 열 수 없습니다. 재정은 가짜 자료를 보여 주지만 <b>교적·부서 관리는 이 사이트에 있는 자료가 그대로 보입니다.</b> 실제 교인 자료가 있는 사이트에서는 절대 켜지 마세요.</p>'
    . (demo_account()
        ? notice('warn', '체험 계정이 켜져 있습니다.') . post_button(url('/admin/settings'), '체험 계정 끄기', ['act' => 'demo_off'], 'btn', '', 'ban')
        : (is_personal_site()
            ? post_button(url('/admin/settings'), '체험 계정 켜기', ['act' => 'demo_on'], 'btn', '누구나 demo / 1234 로 들어올 수 있게 됩니다. 켤까요?', 'user-plus')
            // 개인이 아닌 사이트는 확인 칸을 직접 골라야 켜진다 (서버가 이 값을 확인한다)
            : '<form method="post" action="' . h(url('/admin/settings')) . '" class="stack">' . csrf_field() . '<input type="hidden" name="act" value="demo_on">'
                . checkbox('이 사이트의 실제 자료(교적·부서 등)가 체험 계정에 보이는 것을 알고 켭니다', 'demo_confirm', false, '실제 교인·직원 정보가 있다면 켜지 마세요.')
                . '<div><button class="btn" type="submit">' . icon('user-plus') . '체험 계정 켜기</button></div></form>'))), admin_tabs($me, 'settings'));
