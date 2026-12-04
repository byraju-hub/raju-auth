<?php
declare(strict_types=1);

// 접속·변경 기록. 기록이 실패해도 본 작업은 막지 않되, 실패는 app.log 에 남긴다.

const AU_ACTIONS = [
    'login' => '로그인',
    'login_fail' => '로그인 실패',
    'logout' => '로그아웃',
    'reauth' => '비밀번호 재확인',
    'signup' => '가입',
    'ticket' => '프로그램 입장',
    'password_change' => '비밀번호 변경',
    'password_reset_self' => '비밀번호 재설정(메일)',
    'temp_password' => '임시 비밀번호 발급',
    'sessions_revoked' => '다른 기기 로그아웃',
    'profile_update' => '내 정보 변경',
    'email_verified' => '이메일 확인',
    'member_request' => '교인 확인 요청',
    'member_verify' => '교인 확인',
    'member_unverify' => '교인 확인 취소',
    'person_link' => '교인 연결',
    'account_suspend' => '계정 정지',
    'account_activate' => '계정 사용',
    'super_set' => '최고관리자 지정',
    'super_unset' => '최고관리자 해제',
    'manager_set' => '계정 담당 지정',
    'manager_unset' => '계정 담당 해제',
    'grant_request' => '사용 신청',
    'grant_active' => '사용 허가',
    'grant_suspend' => '사용 정지',
    'grant_remove' => '사용 허가 삭제',
    'app_manager_set' => '프로그램 책임자 지정',
    'app_manager_unset' => '프로그램 책임자 해제',
    'app_update' => '프로그램 설정 변경',
    'settings_update' => '사이트 설정 변경',
    'note_update' => '메모 변경',
    'invite_create' => '초대 링크 만들기',
    'invite_revoke' => '초대 거두기',
    'invite_accept' => '초대 수락',
    'demo_on' => '체험 계정 켜기',
    'demo_off' => '체험 계정 끄기',
    'account_import' => '교적 계정 가져오기',
];

function audit(string $action, ?int $targetId = null, string $detail = '', ?string $app = null, ?array $actor = null): void
{
    try {
        $actor ??= current_account();
        q(
            'INSERT INTO ' . t('audit_log') . ' (actor_id, actor_name, target_id, app_code, action, detail, ip) VALUES (?,?,?,?,?,?,?)',
            [$actor['id'] ?? null, mb_substr((string)($actor['name'] ?? ''), 0, 50), $targetId, $app, $action, mb_substr($detail, 0, 255), client_ip()]
        );
        // 프로그램에 들어갈 때마다 쌓이는 입장 기록은 90일이 지나면 정리한다 (가끔)
        if (random_int(1, 200) === 1) q('DELETE FROM ' . t('audit_log') . " WHERE action = 'ticket' AND created_at < (NOW() - INTERVAL 90 DAY)");
    } catch (Throwable $e) {
        au_log('error', 'audit: ' . $e->getMessage());
    }
}

function action_label(string $a): string
{
    $l = AU_ACTIONS[$a] ?? $a;
    // 교회가 아닌 사이트에서는 '교인' 대신 '구성원'
    if (str_contains($l, '교인')) {
        try {
            $l = str_replace('교인', site_member_word(), $l);
        } catch (Throwable) {
        }
    }
    return $l;
}
