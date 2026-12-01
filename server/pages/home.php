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
        elseif ($me['member_status'] !== 'verified') $error = '교인 확인을 마친 뒤 신청할 수 있습니다.';
        elseif (grant_of((int)$me['id'], $app['code'])) $error = '이미 신청했거나 허가 기록이 있습니다.';
        else {
            q('INSERT INTO ' . t('grants') . " (account_id, app_code, status, requested_at) VALUES (?, ?, 'requested', NOW())", [$me['id'], $app['code']]);
            audit('grant_request', (int)$me['id'], '', $app['code']);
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
        $mine .= '<li><a class="app" href="' . h($app['base_path']) . '"><span class="app-name">' . h($app['name']) . '</span>'
            . ($a['manager'] ? '<span class="tag">책임자</span>' : '') . '</a></li>';
        continue;
    }
    if ($app['signup_mode'] !== 'approval' || ($g['status'] ?? '') === 'suspended') continue;
    if (($g['status'] ?? '') === 'requested') {
        $state = '<span class="muted">신청함 · 담당자 확인 중</span>';
    } elseif ($me['member_status'] !== 'verified') {
        $state = '<span class="muted">교인 확인 뒤 신청</span>';
    } elseif ($g === null) {
        $state = post_button(url('/'), '사용 신청', ['act' => 'request_grant', 'app' => $app['code']], 'btn small');
    } else {
        $state = '<span class="muted">' . h(RajuAuthClient::denyMessage($a['reason'], $app['name'])) . '</span>';
    }
    $others .= '<li class="row-between"><span>' . h($app['name']) . '</span>' . $state . '</li>';
}

$member = is_demo($me) ? notice('info', '체험 계정입니다. 모든 프로그램에서 가짜 자료를 보여 주고, 바꾼 내용은 저장되지 않습니다.') : match ($me['member_status']) {
    'verified' => '',
    'requested' => notice('info', '교인 확인을 요청했습니다. 담당자가 확인하면 업무 프로그램 사용을 신청할 수 있습니다.'),
    default => '<div class="panel"><p><b>이 교회 교인이신가요?</b> 교인 확인을 요청하면 담당자가 본인을 확인하고 교적과 연결합니다. 교적·재정 같은 업무 프로그램은 교인 확인을 마친 계정만 신청할 수 있습니다.</p>'
        . post_button(url('/'), '교인 확인 요청', ['act' => 'request_member'], 'btn') . '</div>',
};

$emailNote = '';
if (mail_enabled() && $me['email'] !== '' && $me['verified_email'] !== $me['email']) {
    $emailNote = notice('info', '이메일(' . h($me['email']) . ')을 아직 확인하지 않았습니다. <a href="' . h(url('/me')) . '">내 정보</a>에서 확인 메일을 다시 보낼 수 있습니다.');
}

render('첫 화면', '<h1>' . h($me['name']) . '님</h1>' . flash_html() . ($error !== '' ? notice('err', h($error)) : '') . $emailNote
    . '<h2>내 프로그램</h2>' . ($mine !== '' ? '<ul class="apps">' . $mine . '</ul>' : '<p class="muted">아직 쓸 수 있는 프로그램이 없습니다.</p>')
    . ($others !== '' ? '<h2>사용 신청</h2><ul class="list">' . $others . '</ul>' : '')
    . $member);
