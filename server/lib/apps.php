<?php
declare(strict_types=1);

// 프로그램 목록, 사용 허가, 1회용 입장권.
// 들어갈 수 있는지의 판단은 연결 파일(RajuAuthClient::decideAccess)을 그대로 쓴다. 각 프로그램과 판단이 어긋나지 않게.

const LEVEL_LABELS = [1 => '1 기본', 2 => '2 최근 확인', 3 => '3 인증 앱'];
const MODE_LABELS = ['open' => '가입 즉시 사용', 'approval' => '담당자 허가', 'private' => '본인 전용'];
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

/** 이 프로그램에 사용 허가가 살아 있는 책임자가 한 명뿐인가 */
function last_active_manager(string $code): bool
{
    return (int)val('SELECT COUNT(*) FROM ' . t('grants') . " WHERE app_code = ? AND is_manager = 1 AND status = 'active'", [$code]) <= 1;
}

/** @return string[] 이 사람이 유일한 책임자인 본인 전용 프로그램 (계정을 지우면 아무도 관리할 수 없게 되는 것) */
function sole_private_apps(int $accountId): array
{
    $codes = array_column(rows('SELECT g.app_code FROM ' . t('grants') . ' g JOIN ' . t('apps') . " a ON a.code = g.app_code
        WHERE a.signup_mode = 'private' AND g.account_id = ? AND g.is_manager = 1 AND g.status = 'active'", [$accountId]), 'app_code');
    return array_values(array_filter($codes, 'last_active_manager'));
}

/** 이 프로그램의 설정과 사용 허가를 정할 수 있는가 (최고관리자, 그 프로그램의 책임자. 본인 전용은 책임자만) */
function can_manage_app(array $me, string $code): bool
{
    $app = app_by_code($code);
    if (!$app) return false;
    if ($app['signup_mode'] !== 'private') return is_super($me) || app_access($me, $app)['manager'];
    // 본인 전용은 "사용"을 꺼 둔 동안에도 책임자가 관리할 수 있어야 한다(그러지 않으면 다시 켤 수 없다)
    $g = grant_of((int)$me['id'], $code);
    return !is_demo($me) && ($g['status'] ?? '') === 'active' && (int)$g['is_manager'] === 1;
}

/** @return string[] 이 사람이 책임자로 있는 프로그램 이름표 */
function managed_app_codes(array $me): array
{
    $out = [];
    foreach (all_apps() as $app) {
        if (can_manage_app($me, $app['code'])) $out[] = $app['code'];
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
function send_with_ticket(array $sess, array $app, string $return, bool $silent = false): never
{
    $n = (int)val('SELECT COUNT(*) FROM ' . t('tickets') . ' WHERE account_id = ? AND created_at > (NOW() - INTERVAL 1 MINUTE)', [$sess['id']]);
    if ($n >= TICKETS_PER_MINUTE) {
        if ($silent) redirect($return); // 조용한 입장은 안내 화면도 띄우지 않는다
        render('잠시 뒤 다시', '<h1>잠시 뒤 다시 시도해 주세요</h1><p class="sub">짧은 시간에 너무 많이 요청했습니다.</p>');
    }
    $ticket = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    q('INSERT INTO ' . t('tickets') . ' (token_hash, session_id, account_id, app_code, expires_at) VALUES (?, ?, ?, ?, NOW() + INTERVAL ' . RajuAuthClient::TICKET_SECONDS . ' SECOND)',
        [hash('sha256', $ticket), $sess['session_id'], $sess['id'], $app['code']]);
    audit('ticket', (int)$sess['id'], '', $app['code']);
    $sep = str_contains($app['callback_path'], '?') ? '&' : '?';
    redirect($app['callback_path'] . $sep . http_build_query(['t' => $ticket, 'r' => app_return($app, $return)]));
}

// ===== 초대 링크 =====
// 프로그램의 책임자가 만든다(연결 파일 createInvite, 또는 관리 › 프로그램). 링크로 가입하거나 수락하면
// 만든 사람이 교인 확인과 사용 허가를 해 준 것으로 본다. payload 는 프로그램이 첫 입장 때 적용한다.

/** 쓸 수 있는 초대 (거두지 않았고, 기간 안이고, 횟수가 남았고, 만든 사람이 지금도 그 프로그램을 쓸 수 있는 것). 없으면 null. */
function find_invite(string $tok, bool $forUpdate = false): ?array
{
    if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $tok)) return null;
    $inv = row('SELECT i.*, a.name AS app_name, a.enabled AS app_enabled, c.name AS creator_name FROM ' . t('invites') . ' i
        JOIN ' . t('apps') . ' a ON a.code = i.app_code LEFT JOIN ' . t('accounts') . ' c ON c.id = i.created_by
        WHERE i.token_hash = ? AND i.revoked_at IS NULL AND i.expires_at > NOW() AND i.used_count < i.max_uses' . ($forUpdate ? ' FOR UPDATE' : ''),
        [hash('sha256', $tok)]);
    if (!$inv) return null;
    // 만든 사람이 정지·탈퇴했거나 사용 허가를 잃었으면, 그 사람이 뿌린 링크도 통하지 않는다
    $creator = account_by_id((int)$inv['created_by']);
    $app = app_by_code((string)$inv['app_code']);
    return $creator && $app && app_access($creator, $app)['allowed'] ? $inv : null;
}

/**
 * 초대를 받아들인다: 교인 확인(아직이면), 사용 허가, 프로그램에 넘길 내용 기록. 묶음으로 처리한다.
 * @return string 안내 글 (빈 글이면 성공)
 */
function accept_invite(string $tok, array $acc): string
{
    if (is_demo($acc)) return '체험 계정은 초대를 받을 수 없습니다.';
    return tx(function () use ($tok, $acc): string {
        $inv = find_invite($tok, true);
        if (!$inv || !(int)$inv['app_enabled']) return '초대 링크가 만료되었거나 이미 쓰였습니다. 보낸 분에게 새 링크를 요청해 주세요.';
        $id = (int)$acc['id'];
        if (val('SELECT 1 FROM ' . t('invite_uses') . ' WHERE invite_id = ? AND account_id = ?', [$inv['id'], $id])) return '';
        if ((app_by_code($inv['app_code'])['signup_mode'] ?? '') === 'private') return $inv['app_name'] . '은(는) 본인 전용이라 초대를 받을 수 없습니다.';
        $g = grant_of($id, $inv['app_code']);
        if (($g['status'] ?? '') === 'suspended') return $inv['app_name'] . ' 사용이 정지된 계정입니다. 담당자에게 문의해 주세요.';
        if ($acc['member_status'] !== 'verified') {
            q('UPDATE ' . t('accounts') . " SET member_status = 'verified', member_verified_by = ?, member_verified_at = NOW() WHERE id = ?", [$inv['created_by'], $id]);
        }
        q('INSERT INTO ' . t('grants') . " (account_id, app_code, status, decided_by, decided_at) VALUES (?, ?, 'active', ?, NOW())
           ON DUPLICATE KEY UPDATE status = 'active', decided_by = VALUES(decided_by), decided_at = NOW()", [$id, $inv['app_code'], $inv['created_by']]);
        q('INSERT INTO ' . t('invite_uses') . ' (invite_id, account_id, app_code, payload) VALUES (?, ?, ?, ?)', [$inv['id'], $id, $inv['app_code'], $inv['payload']]);
        q('UPDATE ' . t('invites') . ' SET used_count = used_count + 1 WHERE id = ?', [$inv['id']]);
        audit('invite_accept', $id, $inv['note'], $inv['app_code'], $acc);
        return '';
    });
}
