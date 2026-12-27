<?php
declare(strict_types=1);

// 교적(ch-manage)과의 연결. 같은 DB 에 교적이 있으면 교인 연결 화면에서 교인을 이름으로 찾아 고른다.
// 교적의 표는 읽기만 한다. 교적이 없는 사이트는 교인 번호를 직접 적는다.

/** 교적 표 앞글자. 설정이 없으면 cm_ */
function cm_prefix(): string
{
    $p = (string)(setting('cm_prefix') ?: 'cm_');
    return valid_prefix($p) ? $p : 'cm_';
}

/** 교적의 교인 표가 읽을 수 있는 모양으로 있는가 (요청 안에서 한 번만 확인) */
function cm_people_available(?PDO $pdo = null, ?string $prefix = null): bool
{
    static $cache = [];
    $pdo ??= db();
    $prefix ??= cm_prefix();
    if (isset($cache[$prefix])) return $cache[$prefix];
    try {
        $st = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME IN (\'id\',\'name\',\'birth_date\',\'phone\',\'purged_on\')');
        $st->execute([$prefix . 'people']);
        return $cache[$prefix] = (int)$st->fetchColumn() === 5;
    } catch (Throwable) {
        return $cache[$prefix] = false;
    }
}

/** 교인 한 명 (이름, 생년월일, 휴대전화 끝자리). 없으면 null. */
function cm_person(string $id): ?array
{
    if ($id === '' || !cm_people_available()) return null;
    return row('SELECT id, name, name_note, birth_date, phone FROM `' . cm_prefix() . 'people` WHERE id = ?', [$id]);
}

/** 이름으로 교인 찾기 (인적사항을 지운 교인은 빼고 20명까지) */
function cm_search_people(string $q): array
{
    if (mb_strlen($q) < 1 || !cm_people_available()) return [];
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $list = rows('SELECT p.id, p.name, p.name_note, p.birth_date, p.phone FROM `' . cm_prefix() . 'people` p
        WHERE p.purged_on IS NULL AND p.name LIKE ? ORDER BY p.name, p.birth_date LIMIT 20', [$like]);
    // 교적 표와 raju-auth 표는 문자 정렬 규칙이 다를 수 있어 표끼리 비교하지 않고 따로 읽는다.
    $linked = [];
    if ($list) {
        $ids = array_column($list, 'id');
        foreach (rows('SELECT person_id, id FROM ' . t('accounts') . ' WHERE person_id IN (' . marks($ids) . ')', $ids) as $r) $linked[$r['person_id']] = (int)$r['id'];
    }
    foreach ($list as &$p) $p['linked_account'] = $linked[$p['id']] ?? null;
    return $list;
}

/** 화면에 보일 교인 이름: 김교인 B (1970-03-02, …1234) */
function cm_person_label(array $p): string
{
    $phone = preg_replace('/\D/', '', (string)$p['phone']);
    $bits = array_filter([(string)($p['birth_date'] ?? ''), $phone !== '' ? '…' . substr($phone, -4) : '']);
    return $p['name'] . ($p['name_note'] ? ' ' . $p['name_note'] : '') . ($bits ? ' (' . implode(', ', $bits) . ')' : '');
}

/**
 * 교적 계정을 raju-auth 계정으로 가져온다 (설치 화면의 "교적 계정으로 시작").
 * 비밀번호 해시를 그대로 옮기므로 비밀번호를 다시 정하지 않아도 된다. 체험 계정은 가져오지 않는다.
 * 교적의 승인 대기 계정은 교인 확인 요청 상태로, 사용·정지 계정은 교인 확인을 마친 상태로 만든다.
 * 교적에서 한 교인에 계정이 여러 개 연결되어 있으면 가장 먼저 만든 계정에만 교인을 연결한다(여기서는 한 교인에 계정 하나).
 * @return int 가져온 계정 수
 */
function cm_import_users(PDO $pdo, string $au, string $cm): int
{
    return $pdo->exec("INSERT INTO `{$au}accounts`
            (login_id, password_hash, name, phone, email, status, member_status, member_requested_at, person_id, member_verified_at,
             is_super, must_change_password, imported_from, created_at, last_login_at, password_changed_at)
        SELECT u.login_id, u.password_hash, u.name, COALESCE(u.phone, ''), COALESCE(u.email, ''),
               IF(u.status = '정지', 'suspended', 'active'),
               IF(u.status = '승인 대기', 'requested', 'verified'),
               IF(u.status = '승인 대기', u.requested_at, NULL),
               IF(EXISTS (SELECT 1 FROM `{$cm}users` d WHERE d.person_id = u.person_id AND d.id < u.id AND COALESCE(d.is_demo, 0) = 0), NULL, NULLIF(u.person_id, '')),
               IF(u.status = '승인 대기', NULL, COALESCE(u.decided_at, NOW())),
               u.is_super, u.must_change_password, 'cm', u.requested_at, u.last_login_at, NULL
          FROM `{$cm}users` u
         WHERE COALESCE(u.is_demo, 0) = 0");
}

/** 교적이 이 DB 에 있고 계정을 가져올 수 있는가. @return array{users: int, supers: int, church: string}|null */
function cm_import_preview(PDO $pdo, string $cm): ?array
{
    if (!valid_prefix($cm)) return null;
    try {
        $users = (int)$pdo->query("SELECT COUNT(*) FROM `{$cm}users` WHERE COALESCE(is_demo, 0) = 0")->fetchColumn();
        $supers = (int)$pdo->query("SELECT COUNT(*) FROM `{$cm}users` WHERE is_super = 1 AND status = '사용' AND COALESCE(is_demo, 0) = 0")->fetchColumn();
        $church = '';
        try {
            $ci = json_decode((string)$pdo->query("SELECT church_info FROM `{$cm}site_settings` WHERE id = 1")->fetchColumn(), true);
            $church = (string)($ci['name'] ?? '');
        } catch (Throwable) {
        }
        return ['users' => $users, 'supers' => $supers, 'church' => $church];
    } catch (Throwable) {
        return null;
    }
}
