<?php
declare(strict_types=1);

// 시도 제한. 비밀번호 맞히기, 가입 반복, 재설정 메일 반복을 막는다.
//   kind      : login 로그인 실패 · reauth 비밀번호 재확인 실패 · signup 가입 · reset 재설정 요청
//   한도      : [같은 아이디 횟수, 같은 IP 횟수, 기간(분), (선택) 같은 아이디+같은 IP 횟수]
//   로그인은 "같은 아이디를 같은 곳에서" 5번 틀리면 그곳만 막는다. 남이 일부러 틀려서 본인을 못 들어오게 하는 일을 막기 위해,
//   아이디 하나에 대한 전체 한도는 훨씬 넉넉하다(25번).

const AU_LIMITS = [
    'login' => [25, 30, 15, 5],
    'reauth' => [5, 30, 15],
    'signup' => [0, 5, 60],
    'reset' => [3, 10, 60],
];

/** 한도를 넘었는가 */
function throttled(string $kind, string $loginId = ''): bool
{
    [$perId, $perIp, $minutes] = AU_LIMITS[$kind];
    $perIdIp = AU_LIMITS[$kind][3] ?? 0;
    $since = "created_at > (NOW() - INTERVAL $minutes MINUTE)";
    if ($perIdIp > 0 && $loginId !== '') {
        $n = (int)val('SELECT COUNT(*) FROM ' . t('attempts') . " WHERE kind = ? AND login_id = ? AND ip = ? AND $since", [$kind, mb_strtolower($loginId), client_ip()]);
        if ($n >= $perIdIp) return true;
    }
    if ($perId > 0 && $loginId !== '') {
        $n = (int)val('SELECT COUNT(*) FROM ' . t('attempts') . " WHERE kind = ? AND login_id = ? AND $since", [$kind, mb_strtolower($loginId)]);
        if ($n >= $perId) return true;
    }
    $n = (int)val('SELECT COUNT(*) FROM ' . t('attempts') . " WHERE kind = ? AND ip = ? AND $since", [$kind, client_ip()]);
    return $n >= $perIp;
}

function record_attempt(string $kind, string $loginId = ''): void
{
    q('INSERT INTO ' . t('attempts') . ' (kind, login_id, ip) VALUES (?, ?, ?)', [$kind, mb_substr(mb_strtolower($loginId), 0, 190), client_ip()]);
    // 오래된 기록은 가끔 정리한다.
    if (random_int(1, 50) === 1) q('DELETE FROM ' . t('attempts') . ' WHERE created_at < (NOW() - INTERVAL 2 DAY)');
}

/** 로그인에 성공하면 그 아이디의 실패 기록을 지운다. */
function clear_attempts(string $kind, string $loginId): void
{
    q('DELETE FROM ' . t('attempts') . ' WHERE kind = ? AND login_id = ?', [$kind, mb_strtolower($loginId)]);
}
