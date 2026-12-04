<?php
declare(strict_types=1);

// 계정: 찾기, 만들기, 비밀번호, 입력 확인.

const STATUS_LABELS = ['active' => '사용', 'suspended' => '정지', 'withdrawn' => '탈퇴'];
/** 교인(교회) 또는 구성원 확인 상태의 이름 */
function member_label(string $status): string
{
    $w = site_member_word();
    return match ($status) {
        'requested' => "{$w} 확인 요청",
        'verified' => "{$w} 확인됨",
        default => "{$w} 확인 전",
    };
}

function account_by_id(int $id): ?array
{
    return row('SELECT * FROM ' . t('accounts') . ' WHERE id = ?', [$id]);
}

/** 로그인은 아이디로만 한다. (대소문자는 DB 정렬 규칙에 따라 구분하지 않는다.) */
function account_by_login(string $login): ?array
{
    return row('SELECT * FROM ' . t('accounts') . ' WHERE login_id = ?', [$login]);
}

function valid_login_id(string $s): ?string
{
    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_.@\-]{2,49}$/', $s)) {
        return '아이디는 영문, 숫자, - _ . @ 로 3자 이상 50자 이하로 만들어 주세요.';
    }
    return null;
}

function valid_password(string $pw, string $pw2, string $login = ''): ?string
{
    $min = (int)setting('password_min');
    if (mb_strlen($pw) < $min) return "비밀번호는 {$min}자 이상으로 만들어 주세요.";
    if (strlen($pw) > 72) return '비밀번호가 너무 깁니다. 영문·숫자는 72자, 한글은 24자까지 쓸 수 있습니다. (그보다 긴 부분은 확인에 쓰이지 않습니다.)';
    if ($pw !== $pw2) return '비밀번호가 서로 일치하지 않습니다.';
    if ($login !== '' && mb_strtolower($pw) === mb_strtolower($login)) return '비밀번호를 아이디와 다르게 만들어 주세요.';
    return null;
}

function valid_email(string $e): bool
{
    return $e === '' || (strlen($e) <= 190 && filter_var($e, FILTER_VALIDATE_EMAIL) !== false);
}

function valid_name(string $n): ?string
{
    return ($n === '' || mb_strlen($n) > 50) ? '이름을 입력해 주세요. (50자 이하)' : null;
}

/** 비밀번호가 맞는지 확인하고, 해시 방식이 오래되었으면 새로 만든다. */
function check_password(array $acc, string $pw): bool
{
    if (!password_verify($pw, (string)$acc['password_hash'])) return false;
    if (password_needs_rehash((string)$acc['password_hash'], PASSWORD_DEFAULT)) {
        q('UPDATE ' . t('accounts') . ' SET password_hash = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $acc['id']]);
    }
    return true;
}

/** 비밀번호를 바꾸면 그 계정의 모든 로그인을 끝낸다. ($keepSession 은 지금 쓰는 세션을 남길 때) */
function set_password(int $id, string $pw, bool $mustChange, ?int $keepSession = null): void
{
    q('UPDATE ' . t('accounts') . ' SET password_hash = ?, must_change_password = ?, password_changed_at = NOW() WHERE id = ?',
        [password_hash($pw, PASSWORD_DEFAULT), $mustChange ? 1 : 0, $id]);
    revoke_sessions($id, $keepSession);
}

/** 담당자가 알려 주기 쉬운 임시 비밀번호 (헷갈리는 글자 0 O 1 l I 는 뺌) */
function temp_password(): string
{
    $chars = 'abcdefghjkmnpqrstuvwxyz23456789';
    $s = '';
    for ($i = 0; $i < 10; $i++) $s .= $chars[random_int(0, strlen($chars) - 1)];
    return substr($s, 0, 5) . '-' . substr($s, 5);
}

/** 사용 중인 최고관리자 수. 마지막 한 명은 해제하거나 정지할 수 없다. */
function active_super_count(): int
{
    return (int)val('SELECT COUNT(*) FROM ' . t('accounts') . " WHERE is_super = 1 AND status = 'active'");
}

/** 계정을 다룰 수 있는 사람인가 (교인 확인, 임시 비밀번호, 정지) */
function can_manage_accounts(array $me): bool
{
    return (int)$me['is_super'] === 1 || (int)$me['is_account_manager'] === 1;
}

/** 계정 담당은 일반 계정만 다룬다. 최고관리자와 다른 계정 담당은 최고관리자만 다룬다. */
function can_manage_account(array $me, array $target): bool
{
    if ((int)$me['is_super'] === 1) return true;
    if ((int)$me['is_account_manager'] !== 1) return false;
    return (int)$target['is_super'] !== 1 && ((int)$target['is_account_manager'] !== 1 || (int)$target['id'] === (int)$me['id']);
}

function is_super(array $me): bool
{
    return (int)$me['is_super'] === 1;
}

/**
 * 가입 양식으로 계정을 만든다 (가입 화면과 초대 링크에서 함께 쓴다).
 * @param array{login_id: string, name: string, phone: string, email: string, member: bool} $f
 * @return int|string 새 계정 번호, 또는 안내 글
 */
function create_account(array $f, string $pw, string $pw2): int|string
{
    if ($e = valid_login_id($f['login_id'])) return $e;
    if ($e = valid_name($f['name'])) return $e;
    if (!valid_email($f['email'])) return '이메일 주소를 확인해 주세요.';
    if ($e = valid_password($pw, $pw2, $f['login_id'])) return $e;
    if (account_by_login($f['login_id'])) return '이미 쓰고 있는 아이디입니다. 다른 아이디를 골라 주세요.';
    try {
        return insert_id('INSERT INTO ' . t('accounts') . ' (login_id, password_hash, name, phone, email, member_status, member_requested_at, password_changed_at) VALUES (?,?,?,?,?,?,?,NOW())', [
            $f['login_id'], password_hash($pw, PASSWORD_DEFAULT), $f['name'], $f['phone'], $f['email'],
            $f['member'] ? 'requested' : 'none', $f['member'] ? date('Y-m-d H:i:s') : null,
        ]);
    } catch (PDOException $e) {
        if ($e->getCode() !== '23000') throw $e;
        return '이미 쓰고 있는 아이디입니다. 다른 아이디를 골라 주세요.'; // 같은 아이디가 동시에 만들어진 경우
    }
}

// ===== 체험 계정 =====
// 데모 사이트용. 아이디·비밀번호가 공개되어 있으므로 모든 프로그램에서 보기만 하고(교적·부서는 그 사이트의 자료가 보이므로 데모 사이트에서만 켠다),
// raju-auth 의 관리 화면·내 정보 변경·비밀번호 변경·사용 신청은 할 수 없다. 최고관리자가 사이트 설정에서 켜고 끈다.
const DEMO_LOGIN = 'demo';
const DEMO_PASSWORD = '1234';

function is_demo(array $acc): bool
{
    return (int)($acc['is_demo'] ?? 0) === 1;
}

function demo_account(): ?array
{
    return row('SELECT * FROM ' . t('accounts') . ' WHERE login_id = ? AND is_demo = 1', [DEMO_LOGIN]);
}

/** @return string 안내 글 (빈 글이면 성공) */
function set_demo_account(bool $on): string
{
    $cur = account_by_login(DEMO_LOGIN);
    if ($on) {
        if ($cur && !is_demo($cur)) return "'" . DEMO_LOGIN . "' 아이디를 이미 다른 사람이 쓰고 있습니다.";
        if (!$cur) {
            q('INSERT INTO ' . t('accounts') . " (login_id, password_hash, name, is_demo, member_status, member_verified_at) VALUES (?, ?, '체험 계정', 1, 'verified', NOW())",
                [DEMO_LOGIN, password_hash(DEMO_PASSWORD, PASSWORD_DEFAULT)]);
        }
    } elseif ($cur && is_demo($cur)) {
        q('DELETE FROM ' . t('accounts') . ' WHERE id = ?', [$cur['id']]);
    }
    return '';
}
