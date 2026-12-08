<?php
// 캡처용 시험 DB(audemo)를 다루는 도구. 내 컴퓨터에서만 쓴다. 접속 정보는 tests/env/db.cnf.
//   php db.php reset            audemo 를 지우고 새로 만든다
//   php db.php sql "SELECT …"   첫 값 하나를 출력
//   php db.php seed             가짜 계정·프로그램·교적·기록을 넣는다 (비밀번호는 환경 변수 DEMO_PASS)
$root = dirname(__DIR__, 2);
$c = parse_ini_file($root . '/tests/env/db.cnf', true, INI_SCANNER_RAW)['client'];
if (!in_array($c['host'] ?? '', ['127.0.0.1', 'localhost', '::1'], true)) { fwrite(STDERR, "로컬 DB 에서만 실행합니다.\n"); exit(1); }
$dsn = "mysql:host={$c['host']};port={$c['port']};charset=utf8mb4";
$pdo = new PDO($dsn, $c['user'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$cmd = $argv[1] ?? '';
if ($cmd === 'reset') {
    $pdo->exec('DROP DATABASE IF EXISTS audemo');
    $pdo->exec('CREATE DATABASE audemo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    exit;
}
$pdo->exec('USE audemo');
$pdo->exec("SET time_zone = '+09:00'");
if ($cmd === 'sql') {
    $st = $pdo->query($argv[2]);
    if ($st->columnCount()) echo $st->fetchColumn();
    exit;
}
if ($cmd !== 'seed') { fwrite(STDERR, "reset | sql | seed\n"); exit(1); }
require $root . '/server/client/raju-auth-client.php';
foreach ([
  ['cm', '교적 관리', '/cm/', 'approval', 2, 10, '0.1.5'], ['fm', '재정 관리', '/fm/', 'approval', 2, 20, '0.1.3'],
  ['dm', '부서 관리', '/dm/', 'approval', 2, 30, '0.1.2'], ['br', '성경통독', '/br/', 'open', 1, 40, '1.4.0'],
] as [$code, $name, $base, $mode, $lv, $sort, $ver]) {
  RajuAuthClient::register($pdo, 'au_', ['code' => $code, 'name' => $name, 'base_path' => $base, 'callback_path' => $base . 'raju.php', 'signup_mode' => $mode, 'required_level' => $lv, 'sort_order' => $sort, 'version' => $ver]);
}
$h = password_hash((string)getenv('DEMO_PASS'), PASSWORD_DEFAULT);
$ins = $pdo->prepare("INSERT INTO au_accounts (login_id, password_hash, name, phone, email, member_status, member_requested_at, member_verified_at, is_account_manager, status, created_at, last_login_at, password_changed_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,NOW())");
$rows = [
 ['office', '이사무', '010-0000-1101', 'office@example.com', 'verified', null, 'NOW', 1, 'active', '-20 days', '-1 hour'],
 ['park', '박성실', '010-0000-1102', 'park@example.com', 'verified', null, 'NOW', 0, 'active', '-18 days', '-2 days'],
 ['han', '한지민', '010-0000-1103', 'han@example.com', 'verified', null, 'NOW', 0, 'active', '-9 days', '-3 hours'],
 ['choi', '최요한', '010-0000-1104', '', 'requested', '-1 day', null, 0, 'active', '-1 day', '-1 day'],
 ['lee', '이새벽', '', '', 'none', null, null, 0, 'active', '-2 days', '-2 days'],
 ['jung', '정하늘', '010-0000-1106', 'jung@example.com', 'verified', null, 'NOW', 0, 'suspended', '-40 days', '-30 days'],
];
$d = fn(?string $s) => $s === null ? null : date('Y-m-d H:i:s', $s === 'NOW' ? time() : strtotime($s));
foreach ($rows as [$l, $n, $ph, $em, $ms, $mr, $mv, $am, $st, $cr, $ll]) $ins->execute([$l, $h, $n, $ph, $em, $ms, $d($mr), $d($mv), $am, $st, $d($cr), $d($ll)]);
$id = fn(string $l) => (int)$pdo->query("SELECT id FROM au_accounts WHERE login_id = '$l'")->fetchColumn();
$g = $pdo->prepare("INSERT INTO au_grants (account_id, app_code, status, is_manager, requested_at, decided_by, decided_at) VALUES (?,?,?,?,?,?,?)");
$admin = $id('admin');
$g->execute([$id('office'), 'cm', 'active', 1, null, $admin, $d('-19 days')]);
$g->execute([$id('park'), 'cm', 'active', 0, null, $id('office'), $d('-15 days')]);
$g->execute([$id('park'), 'fm', 'active', 0, null, $admin, $d('-15 days')]);
$g->execute([$id('han'), 'cm', 'requested', 0, $d('-3 hours'), null, null]);
$g->execute([$id('jung'), 'fm', 'suspended', 0, null, $admin, $d('-30 days')]);
// 교적(가짜)
$pdo->exec("CREATE TABLE IF NOT EXISTS cm_people (id CHAR(36) PRIMARY KEY, name VARCHAR(50), name_note VARCHAR(10) NULL, birth_date DATE NULL, phone VARCHAR(30) NULL, purged_on DATE NULL) DEFAULT CHARSET=utf8mb4");
$pdo->exec("INSERT INTO cm_people (id, name, name_note, birth_date, phone) VALUES
 ('a1111111-1111-1111-1111-111111111111','최요한','A','1985-03-12','010-0000-1104'),
 ('a2222222-2222-2222-2222-222222222222','최요한','B','1962-11-02','010-0000-7788'),
 ('a3333333-3333-3333-3333-333333333333','최은총',NULL,'1990-06-21','010-0000-4455')");
// 기록(가짜)
$a = $pdo->prepare("INSERT INTO au_audit_log (actor_id, actor_name, target_id, app_code, action, detail, ip, created_at) VALUES (?,?,?,?,?,?,?,?)");
$log = [
 [$id('han'), '한지민', $id('han'), null, 'login', '', '203.0.113.21', '-3 hours'],
 [$id('han'), '한지민', $id('han'), 'cm', 'grant_request', '', '203.0.113.21', '-3 hours'],
 [$id('office'), '이사무', $id('office'), 'cm', 'ticket', '', '198.51.100.7', '-1 hour'],
 [null, '', $id('park'), null, 'login_fail', '', '198.51.100.44', '-2 days'],
 [$id('park'), '박성실', $id('park'), null, 'login', '', '198.51.100.12', '-2 days'],
 [$id('choi'), '최요한', $id('choi'), null, 'signup', '교인 확인 요청', '203.0.113.88', '-1 day'],
 [$id('choi'), '최요한', $id('choi'), null, 'member_request', '', '203.0.113.88', '-1 day'],
 [$admin, '김은혜', $id('jung'), null, 'account_suspend', '', '198.51.100.2', '-30 days'],
 [$admin, '김은혜', $id('park'), 'fm', 'grant_active', '', '198.51.100.2', '-15 days'],
 [$admin, '김은혜', $id('office'), null, 'manager_set', '', '198.51.100.2', '-19 days'],
 [$admin, '김은혜', null, null, 'settings_update', '', '198.51.100.2', '-20 days'],
];
foreach ($log as [$ai, $an, $ti, $ap, $ac, $de, $ip, $t]) $a->execute([$ai, $an, $ti, $ap, $ac, $de, $ip, $d($t)]);
echo "seeded\n";
