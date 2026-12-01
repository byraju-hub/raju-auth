<?php
declare(strict_types=1);

// raju-auth 의 로그인 세션. PHP 세션을 쓰지 않고, 쿠키(au_sid)의 무작위 값과 sessions 표의 해시로 확인한다.
// 각 프로그램은 같은 표를 요청마다 읽으므로, 여기서 세션을 끝내면(revoked_at) 모든 프로그램에서 함께 끝난다.

const AU_SESSION_COOKIE = 'au_sid';

/** @return array|null 지금 로그인한 세션 (계정 정보를 a_ 없이 함께 담음). 끝났거나 없으면 null. */
function current_session(): ?array
{
    static $s = false;
    if ($s !== false) return $s;
    $tok = (string)($_COOKIE[AU_SESSION_COOKIE] ?? '');
    if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $tok)) return $s = null;
    $r = row(
        'SELECT s.id AS session_id, s.remember, s.created_at AS session_created, s.reauth_at,
                (s.last_seen_at < NOW() - INTERVAL 60 SECOND) AS seen_stale,
                (s.reauth_at IS NOT NULL AND s.reauth_at >= NOW() - INTERVAL ? HOUR
                    AND s.l2_active_at IS NOT NULL AND s.l2_active_at >= NOW() - INTERVAL ? MINUTE) AS recent,
                (s.l2_active_at IS NULL OR s.l2_active_at < NOW() - INTERVAL 60 SECOND) AS l2_stale,
                a.*
           FROM ' . t('sessions') . ' s JOIN ' . t('accounts') . ' a ON a.id = s.account_id
          WHERE s.token_hash = ? AND s.revoked_at IS NULL AND s.expires_at > NOW()',
        [(int)setting('level2_hours'), (int)setting('level2_idle_minutes'), hash('sha256', $tok)]
    );
    if (!$r || $r['status'] !== 'active') {
        clear_session_cookie();
        return $s = null;
    }
    if ((int)$r['seen_stale']) {
        q('UPDATE ' . t('sessions') . ' SET last_seen_at = NOW(),
               expires_at = IF(remember = 0, GREATEST(expires_at, NOW() + INTERVAL ? HOUR), expires_at) WHERE id = ?',
            [(int)setting('session_idle_hours'), $r['session_id']]);
    }
    return $s = $r;
}

/** 지금 로그인한 계정. 없으면 null. */
function current_account(): ?array
{
    return current_session();
}

/** 로그인 세션을 새로 만든다. 비밀번호를 방금 입력했으므로 보안 수준 2를 만족한 상태로 시작한다. */
function start_session(int $accountId, bool $remember): void
{
    $tok = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $hours = $remember ? (int)setting('remember_days') * 24 : (int)setting('session_idle_hours');
    q('INSERT INTO ' . t('sessions') . " (token_hash, account_id, remember, expires_at, reauth_at, reauth_method, l2_active_at, ip, user_agent)
       VALUES (?, ?, ?, NOW() + INTERVAL $hours HOUR, NOW(), 'password', NOW(), ?, ?)",
        [hash('sha256', $tok), $accountId, $remember ? 1 : 0, client_ip(), user_agent()]);
    q('UPDATE ' . t('accounts') . ' SET last_login_at = NOW() WHERE id = ?', [$accountId]);
    setcookie(AU_SESSION_COOKIE, $tok, cookie_opts($remember ? time() + $hours * 3600 : 0));
    // 오래된 세션 정리 (가끔)
    if (random_int(1, 20) === 1) q('DELETE FROM ' . t('sessions') . ' WHERE expires_at < (NOW() - INTERVAL 90 DAY)');
}

/** 비밀번호를 다시 확인했다. */
function mark_reauth(int $sessionId): void
{
    q('UPDATE ' . t('sessions') . " SET reauth_at = NOW(), reauth_method = 'password', l2_active_at = NOW() WHERE id = ?", [$sessionId]);
}

/** 보안 수준 2 이상 화면을 쓰는 중이라고 적는다. (1분에 한 번) */
function touch_level2(array $sess): void
{
    if ((int)$sess['l2_stale']) q('UPDATE ' . t('sessions') . ' SET l2_active_at = NOW() WHERE id = ?', [$sess['session_id']]);
}

/** 보안 수준을 만족하는가. 수준 3(인증 앱)은 7단계 전까지 수준 2와 같다. */
function level_ok(array $sess, int $level): bool
{
    return $level <= 1 || (int)$sess['recent'] === 1;
}

function end_current_session(): void
{
    $s = current_session();
    if ($s) q('UPDATE ' . t('sessions') . ' SET revoked_at = NOW() WHERE id = ?', [$s['session_id']]);
    clear_session_cookie();
}

/** 이 계정의 모든 로그인을 끝낸다. 모든 프로그램에서 다음 요청 때 로그아웃된다. */
function revoke_sessions(int $accountId, ?int $exceptSessionId = null): int
{
    return q('UPDATE ' . t('sessions') . ' SET revoked_at = NOW() WHERE account_id = ? AND revoked_at IS NULL AND id <> ?',
        [$accountId, $exceptSessionId ?? 0])->rowCount();
}

function clear_session_cookie(): void
{
    if (isset($_COOKIE[AU_SESSION_COOKIE])) {
        setcookie(AU_SESSION_COOKIE, '', cookie_opts(time() - 3600));
        unset($_COOKIE[AU_SESSION_COOKIE]);
    }
}

/** 지금 주소 (로그인 뒤 돌아올 곳) */
function here(): string
{
    return (string)($_SERVER['REQUEST_URI'] ?? url('/'));
}

/**
 * 로그인을 요구한다. 비밀번호 강제 변경 중이면 변경 화면으로 보낸다.
 * $level 이 2 이상이면 최근 비밀번호 확인도 요구한다 (관리 화면).
 */
function require_login(int $level = 1): array
{
    $s = current_session();
    if (!$s) redirect(url('/login', ['next' => here()]));
    if ((int)$s['must_change_password'] === 1 && req_path() !== '/password') redirect(url('/password', ['next' => here()]));
    if (!level_ok($s, $level)) redirect(url('/login', ['next' => here(), 'level' => $level]));
    if ($level >= 2) touch_level2($s);
    return $s;
}
