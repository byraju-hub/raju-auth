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
    'account_withdraw' => '탈퇴 신청',
    'account_delete' => '계정 삭제',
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
        if (random_int(1, 200) === 1) purge_old_records(); // 가끔
    } catch (Throwable $e) {
        au_log('error', 'audit: ' . $e->getMessage());
    }
}

/**
 * 오래된 기록 정리. 프로그램 입장은 90일, 접속 기록(로그인·실패·로그아웃·재확인)은 1년, 메일 링크 요청은 30일.
 * 권한 변경처럼 누가 무엇을 바꿨는지의 기록은 남긴다. 기간은 가입 화면의 동의 글(consent_field)과 같아야 한다.
 */
function purge_old_records(): void
{
    q('DELETE FROM ' . t('audit_log') . " WHERE action = 'ticket' AND created_at < (NOW() - INTERVAL 90 DAY)");
    q('DELETE FROM ' . t('audit_log') . " WHERE action IN ('login', 'login_fail', 'logout', 'reauth') AND created_at < (NOW() - INTERVAL 1 YEAR)");
    q('DELETE FROM ' . t('email_tokens') . ' WHERE created_at < (NOW() - INTERVAL 30 DAY)');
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
