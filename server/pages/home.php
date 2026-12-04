<?php
declare(strict_types=1);

// 첫 화면: 내가 쓸 수 있는 프로그램, 사용 신청, 교인 확인 요청.

$me = require_login();
$error = '';

if (is_post()) {
    if (!csrf_ok()) {
        $error = CSRF_MESSAGE;
    } elseif (is_demo($me)) {
        $error = '체험 계정은 신청할 수 없습니다.';
    } elseif (in_post('act', 20) === 'request_member') {
        if ($me['member_status'] === 'none') {
            q('UPDATE ' . t('accounts') . " SET member_status = 'requested', member_requested_at = NOW() WHERE id = ? AND member_status = 'none'", [$me['id']]);
            audit('member_request', (int)$me['id']);
        }
        redirect(url('/', ['m' => 'member_requested']));
    } elseif (in_post('act', 20) === 'request_grant') {
        $app = app_by_code(in_post('app', 20));
        if (!$app || !(int)$app['enabled'] || $app['signup_mode'] !== 'approval') $error = '신청할 수 없는 프로그램입니다.';
        elseif ($me['member_status'] !== 'verified') $error = site_member_word() . ' 확인을 마친 뒤 신청할 수 있습니다.';
        elseif (grant_of((int)$me['id'], $app['code'])) $error = '이미 신청했거나 허가 기록이 있습니다.';
        else {
            // 같은 신청이 동시에 두 번 들어와도 한 번만 만든다
            $made = q('INSERT IGNORE INTO ' . t('grants') . " (account_id, app_code, status, requested_at) VALUES (?, ?, 'requested', NOW())", [$me['id'], $app['code']])->rowCount();
            if ($made > 0) audit('grant_request', (int)$me['id'], '', $app['code']);
            redirect(url('/', ['m' => 'grant_requested']));
        }
    }
}

$grants = grants_of((int)$me['id']);
$mine = '';
$others = '';
foreach (all_apps() as $app) {
    if (!(int)$app['enabled']) continue;
    $g = $grants[$app['code']] ?? null;
    $a = app_access($me, $app, $g);
    if ($a['allowed']) {
        $mine .= '<li><a class="app" href="' . h($app['base_path']) . '">' . app_icon($app['code'], 'lg') . '<span class="app-name">' . h($app['name'])
            . ($a['manager'] ? '<span class="tag">' . icon('shield-check') . '책임자</span>' : '') . '</span>' . icon('chevron-right') . '</a></li>';
        continue;
    }
    if ($app['signup_mode'] !== 'approval' || ($g['status'] ?? '') === 'suspended') continue;
    if (($g['status'] ?? '') === 'requested') {
        $state = '<span class="state">' . icon('clock') . '신청함 · 담당자 확인 중</span>';
    } elseif ($me['member_status'] !== 'verified') {
        $state = '<span class="state">' . icon('lock-keyhole') . site_member_word() . ' 확인 뒤 신청</span>';
    } elseif ($g === null) {
        $state = post_button(url('/'), '사용 신청', ['act' => 'request_grant', 'app' => $app['code']], 'btn small', '', 'send');
    } else {
        $state = '<span class="state">' . h(RajuAuthClient::denyMessage($a['reason'], $app['name'], site_member_word())) . '</span>';
    }
    $others .= '<li>' . app_icon($app['code']) . '<span class="grow">' . h($app['name']) . '</span>' . $state . '</li>';
}

$member = is_demo($me) ? notice('info', '체험 계정입니다. 모든 프로그램을 구경할 수 있고, 바꾼 내용은 저장되지 않습니다.') : match ($me['member_status']) {
    'verified' => '',
    'requested' => notice('info', site_member_word() . ' 확인을 요청했습니다. 담당자가 확인하면 업무 프로그램 사용을 신청할 수 있습니다.'),
    default => '<section class="card callout">' . hero_icon('user-check') . '<div><p><b>이 ' . (setting('site_kind') === 'church' ? '교회 교인' : '사이트 구성원') . '이신가요?</b> ' . site_member_word() . ' 확인을 요청하면 담당자가 본인을 확인하고 명단과 연결합니다. 업무 프로그램은 확인을 마친 계정만 신청할 수 있습니다.</p>'
        . post_button(url('/'), site_member_word() . ' 확인 요청', ['act' => 'request_member'], 'btn primary', '', 'user-check') . '</div></section>',
};

$emailNote = '';
if (mail_enabled() && $me['email'] !== '' && $me['verified_email'] !== $me['email']) {
    $emailNote = notice('info', '이메일(' . h($me['email']) . ')을 아직 확인하지 않았습니다. <a href="' . h(url('/me')) . '">내 정보</a>에서 확인 메일을 다시 보낼 수 있습니다.');
}

render_app('첫 화면', '<div class="head">' . avatar((string)$me['name'], 'lg') . '<h1>' . h($me['name']) . '님</h1></div>' . flash_html() . ($error !== '' ? notice('err', h($error)) : '') . $emailNote
    . '<h2>내 프로그램</h2>' . ($mine !== '' ? '<ul class="apps">' . $mine . '</ul>' : section_card('', '', empty_state('아직 쓸 수 있는 프로그램이 없습니다.', 'layout-grid')))
    . ($others !== '' ? section_card('사용 신청', 'send', '<ul class="list">' . $others . '</ul>') : '')
    . $member);
