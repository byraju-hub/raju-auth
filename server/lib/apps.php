<?php
declare(strict_types=1);

// 프로그램 목록, 사용 허가, 1회용 입장권.
// 들어갈 수 있는지의 판단은 연결 파일(RajuAuthClient::decideAccess)을 그대로 쓴다. 각 프로그램과 판단이 어긋나지 않게.

const LEVEL_LABELS = [1 => '1 기본', 2 => '2 최근 확인', 3 => '3 인증 앱'];
const MODE_LABELS = ['open' => '가입 즉시 사용', 'approval' => '담당자 허가'];
const GRANT_LABELS = ['requested' => '신청', 'active' => '사용', 'suspended' => '정지'];
const TICKETS_PER_MINUTE = 20;

/** @return array<int, array> 등록된 프로그램 (순서대로) */
function all_apps(): array
{
    return rows('SELECT * FROM ' . t('apps') . ' ORDER BY sort_order, name');
}

function app_by_code(string $code): ?array
{
    if (!preg_match('/^[a-z][a-z0-9_-]{0,19}$/', $code)) return null;
    return row('SELECT * FROM ' . t('apps') . ' WHERE code = ?', [$code]);
}

function grant_of(int $accountId, string $app): ?array
{
    return row('SELECT * FROM ' . t('grants') . ' WHERE account_id = ? AND app_code = ?', [$accountId, $app]);
}

/** @return array<string, array> 이 계정의 사용 허가 (프로그램 이름표 → 허가) */
function grants_of(int $accountId): array
{
    $out = [];
    foreach (rows('SELECT * FROM ' . t('grants') . ' WHERE account_id = ?', [$accountId]) as $g) $out[$g['app_code']] = $g;
    return $out;
}

/** @return array{allowed: bool, manager: bool, reason: string} */
function app_access(array $account, array $app, ?array $grant = null): array
{
    $grant ??= grant_of((int)$account['id'], (string)$app['code']);
    return RajuAuthClient::decideAccess($account, $app, $grant);
}

/** 이 프로그램의 사용 허가를 정할 수 있는가 (최고관리자, 그 프로그램의 책임자) */
function can_manage_app(array $me, string $code): bool
{
    if (is_super($me)) return true;
    $app = app_by_code($code);
    return $app && app_access($me, $app)['manager'];
}

/** @return string[] 이 사람이 책임자로 있는 프로그램 이름표 */
function managed_app_codes(array $me): array
{
    $out = [];
    foreach (all_apps() as $app) {
        if (is_super($me) || app_access($me, $app)['manager']) $out[] = $app['code'];
    }
    return $out;
}

/** 프로그램 안의 주소로만 돌려보낸다. 맞지 않으면 프로그램 첫 주소. */
function app_return(array $app, string $return): string
{
    return RajuAuthClient::isSafePath($return) && str_starts_with($return, $app['base_path']) ? $return : $app['base_path'];
}

/**
 * 1회용 입장권을 만들어 프로그램의 입장권 주소로 보낸다. 원문은 주소로만 보내고, DB 에는 해시만 둔다.
 */
function send_with_ticket(array $sess, array $app, string $return): never
{
    $n = (int)val('SELECT COUNT(*) FROM ' . t('tickets') . ' WHERE account_id = ? AND created_at > (NOW() - INTERVAL 1 MINUTE)', [$sess['id']]);
    if ($n >= TICKETS_PER_MINUTE) {
        render('잠시 뒤 다시', '<h1>잠시 뒤 다시 시도해 주세요</h1><p class="sub">짧은 시간에 너무 많이 요청했습니다.</p>');
    }
    $ticket = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    q('INSERT INTO ' . t('tickets') . ' (token_hash, session_id, account_id, app_code, expires_at) VALUES (?, ?, ?, ?, NOW() + INTERVAL ' . RajuAuthClient::TICKET_SECONDS . ' SECOND)',
        [hash('sha256', $ticket), $sess['session_id'], $sess['id'], $app['code']]);
    audit('ticket', (int)$sess['id'], '', $app['code']);
    $sep = str_contains($app['callback_path'], '?') ? '&' : '?';
    redirect($app['callback_path'] . $sep . http_build_query(['t' => $ticket, 'r' => app_return($app, $return)]));
}
