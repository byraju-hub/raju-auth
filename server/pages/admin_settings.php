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
if (is_post()) {
    $error = admin_post_error();
    $act = in_post('act', 20);
    if ($error === '' && $act === 'save') {
        $vals = [
            'site_name' => in_post('site_name', 50),
            'signup_enabled' => !empty($_POST['signup_enabled']),
            'mail_driver' => in_post('mail_driver', 10) === 'mail' ? 'mail' : 'off',
            'mail_from' => in_post('mail_from', 190),
        ];
        foreach (NUMBER_SETTINGS as $k => [$label, $min, $max]) {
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
    } elseif ($error === '' && $act === 'test_mail') {
        $to = in_post('to', 190);
        if (!mail_enabled()) $error = '메일이 꺼져 있습니다. 먼저 켜고 저장해 주세요.';
        elseif (!filter_var($to, FILTER_VALIDATE_EMAIL)) $error = '받는 주소를 확인해 주세요.';
        elseif (send_mail($to, '[' . (site_name() ?: 'raju-auth') . '] 시험 메일', "raju-auth 시험 메일입니다.\n받은편지함에 도착했는지, 스팸함으로 가지 않았는지 확인해 주세요.")) $info = '서버가 메일을 받아들였습니다. 받은편지함과 스팸함을 확인해 주세요.';
        else $error = '서버가 메일을 보내지 못했습니다.';
    }
}

$s = settings_all();
$nums = '';
foreach (NUMBER_SETTINGS as $k => [$label, $min, $max, $unit]) {
    $nums .= field($label . " ({$unit})", $k, (string)$s[$k], 'number', ['min' => $min, 'max' => $max, 'required' => true]);
}

render('사이트 설정', admin_tabs($me, 'settings') . '<h1>사이트 설정</h1>' . flash_html()
    . ($error !== '' ? notice('err', h($error)) : '') . ($info !== '' ? notice('ok', h($info)) : '')
    . '<form method="post" action="' . h(url('/admin/settings')) . '">' . csrf_field() . '<input type="hidden" name="act" value="save">'
    . field('교회 이름', 'site_name', (string)$s['site_name'], 'text', ['maxlength' => 50], '로그인 화면 맨 위에 보입니다.')
    . checkbox('본인 가입 받기', 'signup_enabled', (bool)$s['signup_enabled'], '끄면 새 계정은 만들 수 없습니다.')
    . '<h2>로그인과 보안 수준</h2>' . $nums
    . '<h2>메일</h2>'
    . select_field('메일 보내기', 'mail_driver', ['off' => '보내지 않음 (비밀번호 분실은 담당자 발급)', 'mail' => '이 서버에서 보냄 (PHP mail)'], (string)$s['mail_driver'],
        '교회 도메인과 메일 계정, SPF 설정을 마친 뒤 시험 메일이 받은편지함에 도착할 때 켜 주세요. 켜면 이메일 확인과 재설정 화면이 나타납니다.')
    . field('보내는 주소', 'mail_from', (string)$s['mail_from'], 'email', ['maxlength' => 190], '호스팅에 만든 메일 계정 주소')
    . '<div class="actions"><button class="btn primary" type="submit">저장</button></div></form>'
    . (mail_enabled() ? '<h2>시험 메일</h2><form method="post" action="' . h(url('/admin/settings')) . '" class="row-form">' . csrf_field() . '<input type="hidden" name="act" value="test_mail">'
        . field('받는 주소', 'to', '', 'email', ['required' => true]) . '<button class="btn" type="submit">보내기</button></form>' : ''), true);
