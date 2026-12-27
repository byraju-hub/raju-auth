<?php
// raju-auth 1단계 자동 시험. 내 컴퓨터에서만 쓴다.
//   php tests/run.php
// 하는 일: 시험용 DB(autest)를 새로 만들고, server/ 를 tests/env/www/auth 에 복사해 설치 화면으로 설치한 뒤,
// 가짜 프로그램 두 개(/app 담당자 허가·수준 2, /app2 가입 즉시·수준 1)로 입장권 흐름과 즉시 반영을 확인한다.
// DB 접속: 환경 변수 AU_TEST_DB_CNF 가 가리키는 파일(없으면 tests/env/db.cnf)의 [client] 값. 이 파일은 저장소에 올리지 않는다.
declare(strict_types=1);

$ROOT = dirname(__DIR__);
$ENV = __DIR__ . '/env';
$WWW = $ENV . '/www';
$PORT = 8095;
$BASE = "http://127.0.0.1:$PORT";
$DBNAME = 'autest';

// ---------- 준비 ----------
$cnfFile = getenv('AU_TEST_DB_CNF') ?: $ENV . '/db.cnf';
if (!is_file($cnfFile)) exit("DB 접속 파일이 없습니다: $cnfFile
[client] 아래 host, port, user, password 를 적어 주세요. (시험용 DB autest 를 지우고 새로 만들 수 있는 계정)
");
$cnf = parse_ini_file($cnfFile, true, INI_SCANNER_RAW)['client'];
$db = ['host' => $cnf['host'] ?? '127.0.0.1', 'port' => (int)($cnf['port'] ?? 3306), 'user' => $cnf['user'], 'pass' => $cnf['password'] ?? '', 'name' => $DBNAME];
$admin = new PDO("mysql:host={$db['host']};port={$db['port']};charset=utf8mb4", $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$admin->exec("DROP DATABASE IF EXISTS `$DBNAME`");
$admin->exec("CREATE DATABASE `$DBNAME` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

function rrmdir(string $d): void
{
    if (!is_dir($d)) return;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($d);
}
function rcopy(string $from, string $to): void
{
    @mkdir($to, 0777, true);
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $f) {
        $dest = $to . substr($f->getPathname(), strlen($from));
        $f->isDir() ? @mkdir($dest, 0777, true) : copy($f->getPathname(), $dest);
    }
}
// 가짜 교적(ch-manage) 표: raju-auth 설치 화면의 "교적 계정으로 시작"과 교인 검색을 시험한다.
$admin->exec("USE `$DBNAME`");
$admin->exec("CREATE TABLE cm_people (id CHAR(36) PRIMARY KEY, name VARCHAR(50), name_note VARCHAR(10) NULL, birth_date DATE NULL, phone VARCHAR(30) NULL, purged_on DATE NULL) DEFAULT CHARSET=utf8mb4");
$admin->exec("CREATE TABLE cm_users (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, login_id VARCHAR(50), password_hash VARCHAR(255), name VARCHAR(50), phone VARCHAR(20) NOT NULL DEFAULT '', email VARCHAR(100) NOT NULL DEFAULT '',
    person_id CHAR(36) NULL, status ENUM('승인 대기','사용','정지') NOT NULL DEFAULT '승인 대기', grade CHAR(1) NULL, is_super TINYINT(1) NOT NULL DEFAULT 0, requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    decided_at DATETIME NULL, must_change_password TINYINT(1) NOT NULL DEFAULT 0, is_demo TINYINT(1) NOT NULL DEFAULT 0, last_login_at DATETIME NULL) DEFAULT CHARSET=utf8mb4");
$admin->exec("CREATE TABLE cm_site_settings (id INT PRIMARY KEY, church_info TEXT) DEFAULT CHARSET=utf8mb4");
$admin->exec("INSERT INTO cm_site_settings VALUES (1, '{\"name\":\"시험교회\"}')");
$P1 = '11111111-1111-1111-1111-111111111111';
$P2 = '22222222-2222-2222-2222-222222222222';
$admin->exec("INSERT INTO cm_people (id, name, birth_date, phone) VALUES ('$P1', '김교인', '1980-05-01', '010-1234-5678'), ('$P2', '이집사', '1970-01-02', '010-9999-0000'), ('33333333-3333-3333-3333-333333333333', '김지운', NULL, NULL)");
$cmIns = $admin->prepare('INSERT INTO cm_users (login_id, password_hash, name, person_id, status, grade, is_super, is_demo, decided_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())');
$cmIns->execute(['admin', password_hash('admin-pass-1', PASSWORD_DEFAULT), '관리자', null, '사용', 'A', 1, 0]);
$cmIns->execute(['office', password_hash('office-pass-1', PASSWORD_DEFAULT), '이집사', $P2, '사용', 'B', 0, 0]);
$cmIns->execute(['newbie', password_hash('newbie-pass-1', PASSWORD_DEFAULT), '새신청', null, '승인 대기', null, 0, 0]);
$cmIns->execute(['gone', password_hash('gone-pass-1', PASSWORD_DEFAULT), '정지됨', null, '정지', 'C', 0, 0]);
$cmIns->execute(['demo', password_hash('1234', PASSWORD_DEFAULT), '체험 계정', null, '사용', 'A', 1, 1]);

rrmdir($WWW);
rcopy($ROOT . '/server', $WWW . '/auth');
foreach (['app' => ['demo'], 'app2' => ['open1']] as $dir => [$code]) {
    rcopy($ENV . '/fakeapp', "$WWW/$dir");
    file_put_contents("$WWW/$dir/config.php", '<?php return ' . var_export(['app' => $code, 'prefix' => 'au_', 'db' => $db], true) . ';');
}

$log = $ENV . '/server.log';
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$PORT", '-t', $WWW, $ENV . '/router.php'], [0 => ['pipe', 'r'], 1 => ['file', $log, 'w'], 2 => ['file', $log, 'a']], $pipes);
register_shutdown_function(function () use ($srv) {
    proc_terminate($srv);
});
for ($i = 0; $i < 50; $i++) {
    if (@fsockopen('127.0.0.1', $PORT)) break;
    usleep(100000);
}

// ---------- 도우미 ----------
$pass = 0;
$fail = 0;
function ok(bool $cond, string $what, string $extra = ''): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  ✓ $what\n";
    } else {
        $fail++;
        echo "  ✗ $what" . ($extra !== '' ? "\n      " . mb_substr(preg_replace('/\s+/', ' ', strip_tags($extra)), 0, 300) : '') . "\n";
    }
}
function section(string $t): void
{
    echo "\n$t\n";
}

/** 브라우저 하나 (쿠키 보관). 넘겨주기(redirect)는 따라가지 않는다. */
final class Browser
{
    private string $jar;
    public function __construct(public string $name)
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'aujar');
    }
    /** @return array{status: int, location: string, body: string} */
    public function req(string $method, string $url, ?array $post = null, array $headers = []): array
    {
        global $BASE;
        $ch = curl_init(str_starts_with($url, 'http') ? $url : $BASE . $url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 20,
        ]);
        if ($post !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
        if ($headers) curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $res = (string)curl_exec($ch);
        $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $head = substr($res, 0, $hs);
        preg_match('/^Location:\s*(.+)$/mi', $head, $m);
        return ['status' => $status, 'location' => trim($m[1] ?? ''), 'body' => substr($res, $hs), 'head' => $head];
    }
    public function get(string $url): array
    {
        return $this->req('GET', $url);
    }
    /** 화면을 열어 양식의 csrf 를 붙여 보낸다. $page 는 양식이 있는 화면 주소 */
    public function submit(string $page, string $action, array $fields): array
    {
        $html = $this->get($page)['body'];
        preg_match('/name="csrf" value="([^"]+)"/', $html, $m);
        return $this->req('POST', $action, $fields + ['csrf' => $m[1] ?? '']);
    }
    /** 넘겨주기를 끝까지 따라간다 (최대 10번) */
    public function follow(array $r): array
    {
        for ($i = 0; $i < 10 && $r['location'] !== '' && in_array($r['status'], [301, 302, 303], true); $i++) $r = $this->get($r['location']);
        return $r;
    }
    /** 프로그램에 들어가기: 401 이면 안내 주소를 따라 로그인·입장권을 거쳐 다시 연다. */
    public function enter(string $appUrl): array
    {
        $r = $this->get($appUrl);
        if ($r['status'] !== 401) return $r;
        $j = json_decode($r['body'], true);
        return $this->follow($this->get($j['url']));
    }
    public function json(array $r): array
    {
        return json_decode($r['body'], true) ?: [];
    }
}

function pdo(): PDO
{
    global $db;
    static $p = null;
    return $p ??= new PDO("mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4", $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
}
function accountId(string $login): int
{
    $st = pdo()->prepare('SELECT id FROM au_accounts WHERE login_id = ?');
    $st->execute([$login]);
    return (int)$st->fetchColumn();
}

// ---------- 1. 설치 ----------
section('1. 설치');
$inst = new Browser('installer');
$r = $inst->get('/auth/');
ok($r['status'] === 303 && str_ends_with($r['location'], '/auth/install/'), '설치 전에는 설치 화면으로 보냄', $r['location']);
$inst->get('/auth/install/'); // 이 화면이 설치 확인 코드 파일을 만든다
$codeFile = $WWW . '/auth/data/install-code.txt';
ok(is_file($codeFile) && preg_match('/^[a-f0-9]{12}$/', trim((string)file_get_contents($codeFile))) === 1, '설치 화면이 확인 코드 파일을 만듦');
$inst->submit('/auth/install/', '/auth/install/', ['act' => 'check', 'code' => 'wrong-code']);
$r = $inst->submit('/auth/install/', '/auth/install/', ['act' => 'db', 'host' => $db['host'] . ':' . $db['port'], 'name' => $DBNAME, 'user' => $db['user'], 'pass' => $db['pass'], 'prefix' => 'au_']);
ok(!str_contains($inst->get('/auth/install/')['body'], '<h1>사이트와 최고관리자') && !str_contains($inst->get('/auth/install/')['body'], '<h1>데이터베이스를 연결'), '확인 코드가 틀리면 다음 단계로 못 감');
$inst->submit('/auth/install/', '/auth/install/', ['act' => 'check', 'code' => trim((string)file_get_contents($codeFile))]);
$r = $inst->submit('/auth/install/', '/auth/install/', ['act' => 'db', 'host' => $db['host'] . ':' . $db['port'], 'name' => $DBNAME, 'user' => $db['user'], 'pass' => $db['pass'], 'prefix' => 'au_']);
ok(str_contains($inst->get('/auth/install/')['body'], '<h1>사이트와 최고관리자'), 'DB 연결 단계 통과', preg_match('/notice err[^>]*>(.*?)<\/div>/s', $r['body'], $mm) ? $mm[1] : $r['body']);
ok(str_contains($inst->get('/auth/install/')['body'], '교적 계정 4개(최고관리자 1명)'), '설치 화면이 같은 DB 의 교적을 찾음 (체험 계정 빼고 4개)');
$r = $inst->submit('/auth/install/', '/auth/install/', ['act' => 'install', 'mode' => 'import', 'kind' => 'church', 'site' => '시험교회', 'aname' => '', 'login' => '', 'pw' => '', 'pw2' => '']);
ok(str_contains($r['body'], '설치가 끝났습니다'), '교적 계정으로 시작해서 설치 완료', $r['body']);
ok(is_file($WWW . '/auth/data/config.php'), 'data/config.php 생김');
ok(!is_file($codeFile), '설치가 끝나면 확인 코드 파일을 지움');
ok(pdo()->query("SELECT v FROM au_settings WHERE k = 'site_kind'")->fetchColumn() === '"church"' && pdo()->query("SELECT v FROM au_settings WHERE k = 'site_name'")->fetchColumn() === json_encode('시험교회', JSON_UNESCAPED_UNICODE), '설치 때 고른 사이트 종류와 이름이 저장됨');
ok(str_contains($inst->get('/auth/install/')['body'], '이미 설치되어'), '설치 화면을 다시 열면 "이미 설치됨"');
ok((int)pdo()->query("SELECT v FROM au_meta WHERE k = 'contract_version'")->fetchColumn() === 6, '연결 규칙 버전 6 기록');
$imp = pdo()->query("SELECT login_id, status, member_status, person_id, is_super, imported_from FROM au_accounts ORDER BY login_id")->fetchAll(PDO::FETCH_UNIQUE);
ok(count($imp) === 4 && !isset($imp['demo']), '교적 계정 4개를 가져오고 체험 계정은 빼놓음', json_encode($imp, JSON_UNESCAPED_UNICODE));
ok(($imp['admin']['is_super'] ?? 0) == 1 && ($imp['office']['person_id'] ?? '') === $P2 && ($imp['office']['member_status'] ?? '') === 'verified', '최고관리자 그대로, 교인 연결 그대로');
ok(($imp['newbie']['member_status'] ?? '') === 'requested' && ($imp['gone']['status'] ?? '') === 'suspended', '승인 대기는 교인 확인 요청, 정지는 정지');
ok(RajuAuthClientDetect(), '연결 파일 detect() 가 설치를 찾음');
function RajuAuthClientDetect(): bool
{
    global $ROOT;
    require_once $ROOT . '/server/client/raju-auth-client.php';
    $d = RajuAuthClient::detect(pdo(), 'au_');
    return $d['installed'] && $d['contract'] === RajuAuthClient::CONTRACT;
}
ok($inst->get('/auth/lib/db.php')['status'] === 403 && $inst->get('/auth/data/config.php')['status'] === 403, '서버용 폴더는 열리지 않음 (시험 라우터 기준)');

// 프로그램 등록 (각 프로그램의 설치 화면이 하는 일)
RajuAuthClient::register(pdo(), 'au_', ['code' => 'demo', 'name' => '시험 업무', 'base_path' => '/app/', 'callback_path' => '/app/callback.php', 'required_level' => 2, 'signup_mode' => 'approval', 'version' => '0.0.1']);
RajuAuthClient::register(pdo(), 'au_', ['code' => 'open1', 'name' => '시험 통독', 'base_path' => '/app2/', 'callback_path' => '/app2/callback.php', 'required_level' => 1, 'signup_mode' => 'open']);
ok((int)pdo()->query('SELECT COUNT(*) FROM au_apps')->fetchColumn() === 2, '프로그램 두 개 등록');

// ---------- 2. 로그인과 CSRF·시도 제한 ----------
section('2. 로그인');
$A = new Browser('admin');
$r = $A->req('POST', '/auth/login', ['act' => 'login', 'login_id' => 'admin', 'password' => 'admin-pass-1']);
ok($r['status'] === 200 && str_contains($r['body'], '화면이 오래되었습니다'), 'csrf 없는 로그인은 거절');
$r = $A->follow($A->submit('/auth/login', '/auth/login', ['act' => 'login', 'login_id' => 'admin', 'password' => 'admin-pass-1']));
ok(str_contains($r['body'], '관리자님') && str_contains($r['body'], '시험 업무'), '관리자 로그인 → 첫 화면에 모든 프로그램', $r['body']);

$O = new Browser('office');
$r = $O->follow($O->submit('/auth/login', '/auth/login', ['act' => 'login', 'login_id' => 'office', 'password' => 'office-pass-1']));
ok(str_contains($r['body'], '이집사님'), '교적에서 가져온 계정은 교적 비밀번호 그대로 로그인', $r['body']);
$X = new Browser('attacker');
for ($i = 0; $i < 5; $i++) $X->submit('/auth/login', '/auth/login', ['act' => 'login', 'login_id' => 'admin', 'password' => 'wrong']);
$r = $X->submit('/auth/login', '/auth/login', ['act' => 'login', 'login_id' => 'admin', 'password' => 'admin-pass-1']);
ok(str_contains($r['body'], '15분 뒤'), '다섯 번 틀리면 맞는 비밀번호도 15분 동안 막음');
pdo()->exec("DELETE FROM au_attempts");

// ---------- 3. 가입과 가입 즉시 사용 ----------
section('3. 가입');
$U = new Browser('user');
$r = $U->submit('/auth/signup', '/auth/signup', ['login_id' => 'kim', 'name' => '김교인', 'password' => 'kim-pass-11', 'password2' => 'kim-pass-11']);
ok($r['status'] === 200 && str_contains($r['body'], '동의해 주세요') && accountId('kim') === 0, '개인정보 동의 없이는 가입되지 않음', $r['body']);
ok(!str_contains($r['body'], '처리방침 보기'), '처리방침 주소가 없으면 링크 없이 동의만');
$r = $U->submit('/auth/signup', '/auth/signup', ['agree' => '1', 'login_id' => 'kim', 'name' => '김교인', 'password' => 'kim-pass-11', 'password2' => 'kim-pass-11', 'member' => '1', 'email' => '']);
ok($r['status'] === 303 && str_contains($r['location'], 'm=welcome'), '가입하면 바로 로그인', $r['body']);
$r = $U->submit('/auth/signup', '/auth/signup', ['agree' => '1', 'login_id' => 'KIM', 'name' => '다른', 'password' => 'x-pass-1234', 'password2' => 'x-pass-1234']);
$Uid = accountId('kim');
ok((int)pdo()->query("SELECT COUNT(*) FROM au_accounts WHERE login_id IN ('kim','KIM')")->fetchColumn() === 1, '대소문자만 다른 아이디는 새로 만들지 않음');
ok(pdo()->query("SELECT member_status FROM au_accounts WHERE id = $Uid")->fetchColumn() === 'requested', '"교인입니다"를 고르면 확인 요청 상태');

$r = $U->get('/app2/');
ok($r['status'] === 401 && $U->json($r)['reason'] === 'login', '프로그램 세션이 없으면 login 으로 보냄');
$loginUrl = $U->json($r)['url'];
$r = $U->get($loginUrl);
ok($r['status'] === 303 && str_starts_with($r['location'], '/app2/callback.php?t='), '이미 로그인했으면 입장권을 붙여 바로 돌려보냄', $r['location']);
$cb = $r['location'];
$r = $U->follow($U->get($cb));
ok($r['status'] === 200 && ($U->json($r)['account']['name'] ?? '') === '김교인', '입장권으로 가입 즉시 사용 프로그램에 들어감', $r['body']);
$r2 = (new Browser('replay'))->get($cb);
ok($r2['status'] === 401, '같은 입장권은 두 번 쓸 수 없음');
// 조용한 입장 (연결 규칙 6)
$r = $U->get('/auth/login?app=open1&return=' . rawurlencode('/app2/books?id=3') . '&silent=1');
ok($r['status'] === 303 && str_starts_with($r['location'], '/app2/callback.php?t='), '조용한 입장: 로그인했으면 입장권', $r['location']);
$r = (new Browser('anon-silent'))->get('/auth/login?app=open1&return=' . rawurlencode('/app2/books?id=3') . '&silent=1');
ok($r['status'] === 303 && $r['location'] === '/app2/books?id=3', '조용한 입장: 로그인하지 않았으면 로그인 화면 없이 그냥 돌려보냄', $r['status'] . ' ' . $r['location']);
$r = $U->get('/auth/login?app=demo&return=/app/&silent=1');
ok($r['status'] === 303 && $r['location'] === '/app/', '조용한 입장: 사용 허가·보안 수준이 모자라도 안내 화면 없이 돌려보냄', $r['status'] . ' ' . $r['location']);
$r = $U->get('/auth/login?app=open1&return=' . rawurlencode('https://evil.example/') . '&silent=1');
ok($r['status'] === 303 && str_starts_with($r['location'], '/app2/callback.php') && !str_contains($r['location'], 'evil'), '조용한 입장도 돌아갈 주소를 거름', $r['location']);

// ---------- 4. 담당자 허가 프로그램 ----------
section('4. 담당자 허가');
$r = $U->enter('/app/');
ok($r['status'] === 200 && str_contains($r['body'], '교인 확인'), '교인 확인 전에는 업무 프로그램이 막히고 안내가 나옴', $r['body']);
$r = $A->get("/auth/admin/account?id=$Uid&pq=" . rawurlencode('김'));
ok(str_contains($r['body'], '김교인 (1980-05-01, …5678)') && str_contains($r['body'], '김지운') && !str_contains($r['body'], '이집사 ('), '교인 확인 화면에서 교적 교인을 이름으로 찾음', $r['body']);
$r = $A->submit("/auth/admin/account?id=$Uid", "/auth/admin/account?id=$Uid", ['act' => 'member_verify', 'person_id' => $P2]);
ok(str_contains($r['body'], '이미 다른 계정과 연결'), '다른 계정과 연결된 교인은 고를 수 없음', $r['body']);
$r = $A->submit("/auth/admin/account?id=$Uid", "/auth/admin/account?id=$Uid", ['act' => 'member_verify', 'person_id' => $P1]);
ok($r['status'] === 303, '관리자가 교인 확인하고 교적 교인과 연결', $r['body']);
ok(str_contains($A->get("/auth/admin/account?id=$Uid")['body'], '김교인 (1980-05-01'), '계정 화면에 연결한 교인 이름이 보임');
$r = $U->enter('/app/');
ok(str_contains($r['body'], '사용 신청'), '교인 확인 뒤에는 사용 신청 버튼', $r['body']);
$r = $U->submit('/auth/', '/auth/', ['act' => 'request_grant', 'app' => 'demo']);
ok(pdo()->query("SELECT status FROM au_grants WHERE account_id = $Uid AND app_code = 'demo'")->fetchColumn() === 'requested', '사용 신청 기록');
$r = $A->submit("/auth/admin/account?id=$Uid", "/auth/admin/account?id=$Uid", ['act' => 'grant_active', 'app' => 'demo']);
$r = $U->enter('/app/');
$acc = $U->json($r)['account'] ?? [];
ok($r['status'] === 200 && ($acc['person_id'] ?? '') === $P1 && $acc['member_verified'] === true && $acc['is_manager'] === false, '허가 뒤 들어감 (교적 교인 번호(UUID)와 확인 여부 전달)', $r['body']);

// ---------- 5. 보안 수준 2 ----------
section('5. 보안 수준 2');
pdo()->exec("UPDATE au_sessions SET l2_active_at = NOW() - INTERVAL 31 MINUTE WHERE account_id = $Uid");
$r = $U->get('/app/');
ok($r['status'] === 401 && $U->json($r)['reason'] === 'reauth', '30분 쓰지 않으면 reauth');
$r2 = $U->get('/app2/');
ok($r2['status'] === 200, '수준 1 프로그램은 그대로 사용');
$reauthUrl = $U->json($r)['url'];
$r = $U->get($reauthUrl);
ok($r['status'] === 200 && str_contains($r['body'], '비밀번호 확인'), 'raju-auth 가 비밀번호만 다시 물음');
$r = $U->follow($U->submit($reauthUrl, $reauthUrl, ['act' => 'reauth', 'password' => 'kim-pass-11']));
ok($r['status'] === 200 && ($U->json($r)['account']['id'] ?? 0) === $Uid, '재확인 뒤 다시 들어감', $r['body']);
pdo()->exec("UPDATE au_sessions SET reauth_at = NOW() - INTERVAL 9 HOUR WHERE account_id = $Uid");
ok($U->get('/app/')['status'] === 401, '마지막 비밀번호 입력이 8시간을 넘으면 reauth');
pdo()->exec("UPDATE au_sessions SET reauth_at = NOW() WHERE account_id = $Uid");
ok($U->get('/app/')['status'] === 200, '8시간 안이면 통과');
ok($U->get('/app2/?level=2')['status'] === 200 && $U->get('/app2/?level=3')['status'] === 200, '작업별 수준 요구(level=2·3)도 확인 (3은 아직 2와 같음)');

// ---------- 6. 한 곳에서 로그아웃 ----------
section('6. 로그아웃');
$r = $U->get('/app/logout.php');
ok(str_starts_with($r['location'], '/auth/logout?app=demo'), '프로그램 로그아웃 → raju-auth 로그아웃으로');
$r = $U->get($r['location']);
ok($r['status'] === 200 && !str_contains($r['body'], 'data-autosubmit'), '다른 곳에서 온 GET 은 스스로 제출하지 않음');
$r = $U->submit('/auth/logout?app=demo', '/auth/logout?app=demo', []);
ok($r['status'] === 303 && str_contains($r['location'], 'logged_out'), '로그아웃');
ok($U->get('/app2/')['status'] === 401, '다른 프로그램도 바로 로그아웃됨');
$r = $U->get('/auth/');
ok($r['status'] === 303 && str_contains($r['location'], '/auth/login'), 'raju-auth 첫 화면도 로그인 필요');

// ---------- 7. 정지 ----------
section('7. 정지와 비밀번호 변경');
$U->submit('/auth/login', '/auth/login', ['act' => 'login', 'login_id' => 'kim', 'password' => 'kim-pass-11']);
ok($U->enter('/app2/')['status'] === 200, '다시 로그인해서 들어감');
$A->submit("/auth/admin/account?id=$Uid", "/auth/admin/account?id=$Uid", ['act' => 'suspend']);
ok($U->get('/app2/')['status'] === 401, '정지하면 프로그램에서 바로 끝남');
$r = $U->submit('/auth/login', '/auth/login', ['act' => 'login', 'login_id' => 'kim', 'password' => 'kim-pass-11']);
ok(str_contains($r['body'], '정지된 계정'), '정지된 계정은 로그인 불가');
$A->submit("/auth/admin/account?id=$Uid", "/auth/admin/account?id=$Uid", ['act' => 'activate']);

// 두 기기에서 로그인 → 한쪽에서 비밀번호 변경 → 다른 기기의 프로그램 세션 끝
$U->submit('/auth/login', '/auth/login', ['act' => 'login', 'login_id' => 'kim', 'password' => 'kim-pass-11']);
$U2 = new Browser('user-phone');
$U2->submit('/auth/login', '/auth/login', ['act' => 'login', 'login_id' => 'kim', 'password' => 'kim-pass-11']);
ok($U2->enter('/app2/')['status'] === 200, '두 번째 기기에서 들어감');
$r = $U->submit('/auth/password', '/auth/password', ['current' => 'kim-pass-11', 'password' => 'kim-pass-22', 'password2' => 'kim-pass-22']);
ok($r['status'] === 303, '비밀번호 변경', $r['body']);
ok($U2->get('/app2/')['status'] === 401, '다른 기기의 프로그램 세션이 바로 끝남');
ok($U->get('/auth/')['status'] === 200, '바꾼 기기는 그대로 로그인');

// ---------- 8. 임시 비밀번호 ----------
section('8. 임시 비밀번호');
$r = $A->submit("/auth/admin/account?id=$Uid", "/auth/admin/account?id=$Uid", ['act' => 'temp_password']);
preg_match('/<b class="mono big">([a-z0-9-]+)<\/b>/', $r['body'], $m);
$temp = $m[1] ?? '';
ok($temp !== '', '임시 비밀번호를 한 번 보여 줌');
ok($U->get('/auth/')['status'] === 303, '발급하면 본인의 로그인도 끝남');
$U->submit('/auth/login', '/auth/login', ['act' => 'login', 'login_id' => 'kim', 'password' => $temp]);
$r = $U->get('/auth/login?app=open1&return=/app2/');
ok(str_contains($r['location'], '/auth/password'), '프로그램에 들어가기 전에 새 비밀번호를 정하게 함', $r['location']);
$r = $U->submit('/auth/password?next=/auth/', '/auth/password?next=/auth/', ['password' => 'kim-pass-33', 'password2' => 'kim-pass-33']);
ok($r['status'] === 303 && (int)pdo()->query("SELECT must_change_password FROM au_accounts WHERE id = $Uid")->fetchColumn() === 0, '임시 비밀번호는 지금 비밀번호 없이 새로 정함');

// ---------- 9. 돌아갈 주소 ----------
section('9. 돌아갈 주소와 권한');
foreach (['https://evil.example/x', '//evil.example/x', '/\\evil.example', '/app2/../app/', '/app2/%2e%2e/app/', '/app2/./x', '/app/'] as $bad) {
    $r = $U->get('/auth/login?app=open1&return=' . rawurlencode($bad));
    parse_str((string)parse_url($r['location'], PHP_URL_QUERY), $qs);
    ok(str_starts_with($r['location'], '/app2/callback.php') && ($qs['r'] ?? '') === '/app2/', "돌아갈 주소 거름: $bad", $r['location']);
}
$r = $U->get('/auth/login?app=open1&return=' . rawurlencode('/app2/books?id=3&v=a/../b'));
parse_str((string)parse_url($r['location'], PHP_URL_QUERY), $qs);
ok(($qs['r'] ?? '') === '/app2/books?id=3&v=a/../b', '프로그램 안의 주소(물음표 뒤 값 포함)는 그대로 돌려보냄', $r['location']);
$r = $U->get('/auth/login?next=' . rawurlencode('https://evil.example/'));
ok($r['location'] === '/auth/', 'raju-auth 안 next 도 다른 사이트는 거름', $r['location']);
$r = $U->get('/auth/admin');
ok($r['status'] === 403, '일반 계정은 관리 화면 불가');
$Aid = accountId('admin');
$r = $A->submit("/auth/admin/account?id=$Aid", "/auth/admin/account?id=$Aid", ['act' => 'super_unset']);
ok(str_contains($r['body'], '마지막 최고관리자'), '마지막 최고관리자는 해제할 수 없음');
$r = $U->get('/auth/login?app=nope');
ok(str_contains($r['body'], '알 수 없는 프로그램'), '등록되지 않은 프로그램은 거절');

// 계정 담당 지정 → 관리 화면에 들어오지만 최고관리자 일은 못 함
$A->submit("/auth/admin/account?id=$Uid", "/auth/admin/account?id=$Uid", ['act' => 'manager_set']);
pdo()->exec("UPDATE au_sessions SET reauth_at = NOW(), l2_active_at = NOW() WHERE account_id = $Uid");
ok($U->get('/auth/admin')['status'] === 200, '계정 담당은 관리 화면에 들어옴');
$r = $U->submit("/auth/admin/account?id=$Aid", "/auth/admin/account?id=$Aid", ['act' => 'temp_password']);
ok(str_contains($r['body'], '권한이 없습니다'), '계정 담당은 최고관리자의 비밀번호를 바꿀 수 없음');
$r = $U->get('/auth/admin/settings');
ok($r['status'] === 303, '계정 담당은 사이트 설정 불가');

// 관리 화면도 보안 수준 2
pdo()->exec("UPDATE au_sessions SET l2_active_at = NOW() - INTERVAL 31 MINUTE WHERE account_id = $Uid");
$r = $U->get('/auth/admin');
ok($r['status'] === 303 && str_contains($r['location'], 'level=2'), '관리 화면도 30분 쓰지 않으면 비밀번호 재확인', $r['location']);

// ---------- 비밀번호 확인 (연결 규칙 3) ----------
section('9-1. 비밀번호 확인');
$vp = new RajuAuthClient(pdo(), ['app' => 'open1', 'prefix' => 'au_', 'auth_url' => '/auth']);
$sidRow = pdo()->query("SELECT id, account_id FROM au_sessions WHERE account_id = $Aid AND revoked_at IS NULL ORDER BY id DESC LIMIT 1")->fetch();
$state = ['sid' => (int)$sidRow['id'], 'aid' => $Aid, 'app' => 'open1'];
pdo()->exec('DELETE FROM au_attempts');
ok($vp->verifyPassword($state, 'admin-pass-1') === 'ok', '맞는 비밀번호는 ok');
ok($vp->verifyPassword($state, 'nope') === 'wrong', '틀리면 wrong');
ok($vp->verifyPassword(['sid' => 999999, 'aid' => $Aid, 'app' => 'open1'], 'admin-pass-1') === 'login', '없는 세션은 login');
ok($vp->verifyPassword(['sid' => $state['sid'], 'aid' => $Aid, 'app' => 'demo'], 'admin-pass-1') === 'login', '다른 프로그램의 상태는 받지 않음');
for ($i = 0; $i < 5; $i++) $vp->verifyPassword($state, 'nope');
ok($vp->verifyPassword($state, 'admin-pass-1') === 'throttled', '여러 번 틀리면 맞아도 막음');
pdo()->exec('DELETE FROM au_attempts');

// ---------- 10. 체험 계정과 초대 링크 ----------
section('10. 체험 계정과 초대');
pdo()->exec("UPDATE au_sessions SET reauth_at = NOW(), l2_active_at = NOW() WHERE account_id = $Aid");
$r = $A->submit('/auth/admin/settings', '/auth/admin/settings', ['act' => 'demo_on']);
ok(str_contains($r['body'], '실제 자료도 보게') && (int)pdo()->query("SELECT COUNT(*) FROM au_accounts WHERE is_demo = 1")->fetchColumn() === 0, '교회 사이트에서는 확인 없이 체험 계정을 켤 수 없음');
$r = $A->submit('/auth/admin/settings', '/auth/admin/settings', ['act' => 'demo_on', 'demo_confirm' => '1']);
ok($r['status'] === 303 && (int)pdo()->query("SELECT COUNT(*) FROM au_accounts WHERE login_id = 'demo' AND is_demo = 1 AND is_super = 0")->fetchColumn() === 1, '체험 계정 켜기 (최고관리자 아님)', $r['body']);
$D = new Browser('demo');
ok(str_contains($D->get('/auth/login?demo=1')['body'], '체험 계정: 아이디'), '로그인 화면의 체험 안내 (?demo=1)');
$D->submit('/auth/login', '/auth/login', ['act' => 'login', 'login_id' => 'demo', 'password' => '1234']);
$r = $D->enter('/app/');
$da = $D->json($r)['account'] ?? [];
ok($r['status'] === 200 && $da['is_demo'] === true && $da['is_super'] === false && $da['is_manager'] === false, '체험 계정은 허가 없이 업무 프로그램에 들어가고 is_demo 로 전달', $r['body']);
ok($D->get('/auth/admin')['status'] === 403, '체험 계정은 관리 화면 불가');
ok(str_contains($D->submit('/auth/password', '/auth/password', ['current' => '1234', 'password' => 'xxxxxxxx1', 'password2' => 'xxxxxxxx1'])['body'], '바꿀 수 없습니다'), '체험 계정은 비밀번호 변경 불가');

$ra = new RajuAuthClient(pdo(), ['app' => 'demo', 'prefix' => 'au_', 'auth_url' => '/auth']);
$threw = false;
try { $ra->createInvite($Uid, ['dept' => 3]); } catch (RuntimeException) { $threw = true; }
ok($threw, '책임자가 아니면 초대를 만들 수 없음');
$del = $ra->createInvite($Uid, ['dept' => 4], 7, 1, '위임', true);
ok($del['id'] > 0 && $ra->revokeInvite($del['id']), '프로그램이 맡긴 담당자(delegated)는 만들 수 있음');
$other = new RajuAuthClient(pdo(), ['app' => 'demo', 'prefix' => 'au_', 'auth_url' => '/auth']);
$threw = false;
try { $other->createInvite((int)pdo()->query("SELECT id FROM au_accounts WHERE login_id = 'newbie'")->fetchColumn(), [], 7, 1, '', true); } catch (RuntimeException) { $threw = true; }
ok($threw, '프로그램을 쓸 수 없는 계정은 delegated 여도 만들 수 없음');
$inv = $ra->createInvite($Aid, ['dept' => 3, 'role' => 'teacher'], 7, 1, '유초등부 교사');
ok(str_starts_with($inv['url'], '/auth/invite?t='), '책임자(최고관리자)가 초대 링크를 만듦');
$N = new Browser('invited');
$r = $N->get($inv['url']);
ok(str_contains($r['body'], '시험 업무 초대') && str_contains($r['body'], '관리자</b>님이'), '초대 화면에 프로그램과 보낸 사람', $r['body']);
$r = $N->submit($inv['url'], $inv['url'], ['act' => 'signup', 'agree' => '1', 'login_id' => 'teacher1', 'name' => '박교사', 'password' => 'teach-pass-1', 'password2' => 'teach-pass-1']);
$r = $N->follow($r);
$na = $N->json($r)['account'] ?? [];
ok($r['status'] === 200 && ($na['name'] ?? '') === '박교사' && $na['member_verified'] === true, '초대 링크로 가입하면 교인 확인·사용 허가가 함께 되어 바로 들어감', $r['body']);
$pend = $ra->pendingInvites((int)$na['id']);
ok(count($pend) === 1 && $pend[0]['payload'] === ['dept' => 3, 'role' => 'teacher'] && $pend[0]['created_by'] === $Aid, '프로그램이 초대에 담긴 부서·역할을 받음');
$ra->markInviteApplied($pend[0]['use_id']);
ok($ra->pendingInvites((int)$na['id']) === [], '적용 표시 뒤에는 다시 나오지 않음');
ok(str_contains((new Browser('late'))->get($inv['url'])['body'], '쓸 수 없습니다'), '한 번만 쓰는 초대는 두 번째에 막힘');
$inv2 = $ra->createInvite($Aid, ['dept' => 5], 7, 3);
$K2 = new Browser('existing');
$K2->submit('/auth/login', '/auth/login', ['act' => 'login', 'login_id' => 'newbie', 'password' => 'newbie-pass-1']);
$r = $K2->follow($K2->submit($inv2['url'], $inv2['url'], ['act' => 'accept']));
ok($r['status'] === 200 && ($K2->json($r)['account']['login_id'] ?? '') === 'newbie', '이미 있는 계정도 초대를 받아 들어감', $r['body']);
ok($ra->revokeInvite($inv2['id']) && str_contains((new Browser('x'))->get($inv2['url'])['body'], '쓸 수 없습니다'), '거둔 초대는 쓸 수 없음');
$r = $A->submit('/auth/admin/settings', '/auth/admin/settings', ['act' => 'demo_off']);
ok((int)pdo()->query("SELECT COUNT(*) FROM au_accounts WHERE login_id = 'demo'")->fetchColumn() === 0, '체험 계정 끄기');

// ---------- 11. 화면이 오류 없이 열리는지 ----------
section('10-1. 본인 전용');
pdo()->exec("UPDATE au_sessions SET reauth_at = NOW(), l2_active_at = NOW() WHERE account_id = $Aid");
$threw = false;
try { RajuAuthClient::register(pdo(), 'au_', ['code' => 'mine', 'name' => '비밀 수첩', 'base_path' => '/mine/', 'callback_path' => '/mine/raju.php', 'signup_mode' => 'private']); } catch (InvalidArgumentException) { $threw = true; }
ok($threw && (int)pdo()->query("SELECT COUNT(*) FROM au_apps WHERE code = 'mine'")->fetchColumn() === 0, '교회 사이트에는 본인 전용을 등록할 수 없음');
ok(!str_contains($A->get('/auth/admin/apps')['body'], '본인 전용'), '교회 사이트의 프로그램 화면에는 본인 전용 선택지가 없음');
$r = $A->submit('/auth/admin/apps', '/auth/admin/apps', ['app' => 'open1', 'required_level' => '1', 'signup_mode' => 'private', 'sort_order' => '5', 'enabled' => '1']);
ok(str_contains($r['body'], '개인 사이트에서만') && pdo()->query("SELECT signup_mode FROM au_apps WHERE code = 'open1'")->fetchColumn() === 'open', '주소로 보내도 거절', $r['body']);
$siteForm = fn(string $kind) => ['act' => 'save', 'site_kind' => $kind, 'site_name' => '시험교회', 'signup_enabled' => '1', 'password_min' => '8', 'remember_days' => '30', 'session_idle_hours' => '12', 'level2_hours' => '8', 'level2_idle_minutes' => '30', 'mail_driver' => 'off', 'mail_from' => '', 'mail_daily_limit' => '400'];
$r = $A->submit('/auth/admin/settings', '/auth/admin/settings', $siteForm('personal'));
ok($r['status'] === 303 && pdo()->query("SELECT v FROM au_settings WHERE k = 'site_kind'")->fetchColumn() === '"personal"', '사이트 종류를 개인으로', $r['body']);
ok(str_contains($A->get('/auth/admin/apps')['body'], '본인 전용'), '개인 사이트에는 본인 전용 선택지가 있음');
RajuAuthClient::register(pdo(), 'au_', ['code' => 'mine', 'name' => '비밀 수첩', 'base_path' => '/mine/', 'callback_path' => '/mine/raju.php', 'required_level' => 2, 'signup_mode' => 'private']);
$mine = pdo()->query("SELECT * FROM au_apps WHERE code = 'mine'")->fetch();
ok($mine['signup_mode'] === 'private', '본인 전용으로 등록');
$sup = ['status' => 'active', 'is_demo' => 0, 'is_super' => 1, 'member_status' => 'verified'];
ok(RajuAuthClient::decideAccess($sup, $mine, null)['reason'] === 'private_app', '최고관리자도 허가 없이는 못 들어감');
ok(RajuAuthClient::decideAccess(['is_demo' => 1] + $sup, $mine, ['status' => 'active', 'is_manager' => 0])['allowed'] === false, '체험 계정은 허가가 있어도 못 들어감');
ok(RajuAuthClient::decideAccess(['is_super' => 0, 'member_status' => 'none'] + $sup, $mine, ['status' => 'active', 'is_manager' => 0]) === ['allowed' => true, 'manager' => false, 'reason' => ''], '허가가 있으면 교인 확인 없이 들어감');
ok(!str_contains($A->get('/auth/')['body'], '비밀 수첩') && !str_contains($A->get('/auth/admin/apps')['body'], '비밀 수첩') && !str_contains($A->get("/auth/admin/account?id=$Uid")['body'], '비밀 수첩'), '허가 없는 최고관리자에게는 보이지 않음');
$r = $A->submit('/auth/admin/apps', '/auth/admin/apps', ['app' => 'mine', 'required_level' => '1', 'signup_mode' => 'open', 'sort_order' => '1', 'enabled' => '1']);
ok(str_contains($r['body'], '없는 프로그램') && pdo()->query("SELECT signup_mode FROM au_apps WHERE code = 'mine'")->fetchColumn() === 'private', '남의 본인 전용 설정은 바꿀 수 없음');
$r = $A->submit("/auth/admin/account?id=$Aid", "/auth/admin/account?id=$Uid", ['act' => 'app_manager_set', 'app' => 'mine']);
$r2 = $A->submit("/auth/admin/account?id=$Aid", "/auth/admin/account?id=$Uid", ['act' => 'grant_active', 'app' => 'mine']);
ok((int)pdo()->query("SELECT COUNT(*) FROM au_grants WHERE app_code = 'mine'")->fetchColumn() === 0, '허가 없는 최고관리자는 허가·책임자를 만들 수 없음', $r['body']);
pdo()->exec("INSERT INTO au_grants (account_id, app_code, status, is_manager) VALUES ($Aid, 'mine', 'active', 1)");
ok(str_contains($A->get('/auth/')['body'], '비밀 수첩') && str_contains($A->get('/auth/admin/apps')['body'], '비밀 수첩'), '책임자에게는 보임');
$threw = false;
try { (new RajuAuthClient(pdo(), ['app' => 'mine', 'prefix' => 'au_', 'auth_url' => '/auth']))->createInvite($Aid, [], 7, 1); } catch (RuntimeException) { $threw = true; }
ok($threw, '본인 전용은 초대를 만들 수 없음');
$r = $A->submit('/auth/admin/apps', '/auth/admin/apps', ['app' => 'open1', 'required_level' => '1', 'signup_mode' => 'private', 'sort_order' => '5', 'enabled' => '1']);
ok($r['status'] === 303 && (int)pdo()->query("SELECT is_manager FROM au_grants WHERE app_code = 'open1' AND account_id = $Aid AND status = 'active'")->fetchColumn() === 1, '본인 전용으로 바꾼 사람이 책임자가 됨', $r['body']);
$r = $A->submit('/auth/admin/settings', '/auth/admin/settings', $siteForm('church'));
ok(str_contains($r['body'], '개인이 아닌 사이트로 바꿀 수 없습니다') && pdo()->query("SELECT v FROM au_settings WHERE k = 'site_kind'")->fetchColumn() === '"personal"', '본인 전용이 있으면 교회로 바꿀 수 없음', $r['body']);
$r = $A->submit('/auth/admin/settings', '/auth/admin/settings', $siteForm('company'));
ok(str_contains($r['body'], '개인이 아닌 사이트로 바꿀 수 없습니다') && pdo()->query("SELECT v FROM au_settings WHERE k = 'site_kind'")->fetchColumn() === '"personal"', '본인 전용이 있으면 회사로도 바꿀 수 없음');
$r = $A->submit('/auth/admin/settings', '/auth/admin/settings', $siteForm('nonsense'));
ok(pdo()->query("SELECT v FROM au_settings WHERE k = 'site_kind'")->fetchColumn() === '"personal"', '모르는 종류는 무시됨');
// 0.5.0 에서 본인 전용을 만든 사이트는 마이그레이션이 개인으로 둔다
pdo()->exec("DELETE FROM au_settings WHERE k = 'site_kind'");
foreach (require $ROOT . '/server/migrations/004_site_kind.php' as $sql) pdo()->exec(str_replace('{p}', 'au_', $sql));
ok(pdo()->query("SELECT v FROM au_settings WHERE k = 'site_kind'")->fetchColumn() === '"personal"', '본인 전용이 있는 사이트는 개인으로 옮겨짐');
pdo()->exec("DELETE FROM au_settings WHERE k = 'site_kind'");
pdo()->exec("UPDATE au_apps SET signup_mode = 'open' WHERE code IN ('mine')");
pdo()->exec("UPDATE au_apps SET signup_mode = 'approval' WHERE code = 'open1'");
foreach (require $ROOT . '/server/migrations/004_site_kind.php' as $sql) pdo()->exec(str_replace('{p}', 'au_', $sql));
ok(pdo()->query("SELECT v FROM au_settings WHERE k = 'site_kind'")->fetchColumn() === false, '본인 전용이 없으면 교회 그대로');
pdo()->exec("UPDATE au_apps SET signup_mode = 'open' WHERE code = 'open1'");
foreach (['company' => '회사', 'organization' => '기관', 'other' => '기타', 'church' => '교회'] as $kind => $label) {
    $r = $A->submit('/auth/admin/settings', '/auth/admin/settings', $siteForm($kind));
    $page = $A->get('/auth/admin/settings');
    ok($r['status'] === 303 && pdo()->query("SELECT v FROM au_settings WHERE k = 'site_kind'")->fetchColumn() === '"' . $kind . '"' && str_contains($page['body'], 'value="시험교회"'), "사이트 종류를 {$label}(으)로, 이름도 저장", $r['body']);
}

section('10-1b. 보완 (0.6.1)');
$r = $A->submit('/auth/admin/settings', '/auth/admin/settings', $siteForm('personal'));
pdo()->exec("INSERT INTO au_grants (account_id, app_code, status) VALUES ($Uid, 'open1', 'active') ON DUPLICATE KEY UPDATE status = 'active'");
$r = $A->submit('/auth/admin/apps', '/auth/admin/apps', ['app' => 'open1', 'required_level' => '1', 'signup_mode' => 'private', 'sort_order' => '5', 'enabled' => '1']);
ok(pdo()->query("SELECT status FROM au_grants WHERE account_id = $Uid AND app_code = 'open1'")->fetchColumn() === 'suspended', '본인 전용으로 바꾸면 다른 사람의 사용 허가는 정지됨', $r['body']);
$r = $A->submit('/auth/admin/account?id=' . $Aid, '/auth/admin/account?id=' . $Aid, ['act' => 'grant_suspend', 'app' => 'open1']);
ok(str_contains($r['body'], '마지막 책임자') && pdo()->query("SELECT status FROM au_grants WHERE account_id = $Aid AND app_code = 'open1'")->fetchColumn() === 'active', '본인 전용 프로그램의 마지막 책임자는 정지할 수 없음', $r['body']);
$r = $A->submit('/auth/admin/account?id=' . $Aid, '/auth/admin/account?id=' . $Aid, ['act' => 'app_manager_unset', 'app' => 'open1']);
ok(str_contains($r['body'], '마지막 책임자'), '본인 전용 프로그램의 마지막 책임자는 해제할 수 없음');
$demoId = (int)pdo()->query("SELECT id FROM au_accounts WHERE login_id = 'demo' AND is_demo = 1")->fetchColumn();
if ($demoId > 0) {
    $r = $A->submit('/auth/admin/account?id=' . $demoId, '/auth/admin/account?id=' . $demoId, ['act' => 'temp_password']);
    ok(str_contains($r['body'], '체험 계정에는 쓸 수 없습니다') && (int)pdo()->query("SELECT must_change_password FROM au_accounts WHERE id = $demoId")->fetchColumn() === 0, '체험 계정에는 임시 비밀번호를 발급할 수 없음');
    $r = $A->submit('/auth/admin/account?id=' . $demoId, '/auth/admin/account?id=' . $demoId, ['act' => 'super_set']);
    ok(pdo()->query("SELECT is_super FROM au_accounts WHERE id = $demoId")->fetchColumn() == 0, '체험 계정을 최고관리자로 지정할 수 없음');
}
pdo()->exec("UPDATE au_apps SET signup_mode = 'open' WHERE code = 'open1'");
pdo()->exec("UPDATE au_grants SET status = 'active' WHERE account_id = $Uid AND app_code = 'open1'");
$before = (int)pdo()->query("SELECT COUNT(*) FROM au_attempts WHERE kind = 'signup'")->fetchColumn();
$Dup = new Browser('dupe');
$Dup->submit('/auth/signup', '/auth/signup', ['name' => '중복', 'agree' => '1', 'login_id' => 'kim', 'password' => 'dup-pass-55', 'password2' => 'dup-pass-55']);
ok((int)pdo()->query("SELECT COUNT(*) FROM au_attempts WHERE kind = 'signup'")->fetchColumn() === $before + 1, '이미 쓰는 아이디로 가입을 시도한 것도 횟수에 셈');
pdo()->exec("DELETE FROM au_attempts WHERE kind = 'signup'");
$r = $A->submit('/auth/admin/settings', '/auth/admin/settings', $siteForm('church'));

section('10-1c. 글꼴 (0.6.2)');
$g = new Browser('font-guest');
$r = $g->get('/auth/login');
ok(!str_contains($r['body'], 'data-font') && !str_contains($r['head'], 'fonts.googleapis.com'), '기본 글꼴은 아무것도 내려받지 않음');
$r = $A->submit('/auth/admin/settings', '/auth/admin/settings', $siteForm('church') + ['font' => 'noto-sans-kr']);
ok($r['status'] === 303 && pdo()->query("SELECT v FROM au_settings WHERE k = 'font'")->fetchColumn() === '"noto-sans-kr"', '글꼴을 고르면 저장됨', $r['body']);
$r = $g->get('/auth/login');
ok(str_contains($r['body'], 'data-font="noto-sans-kr"') && str_contains($r['body'], 'fonts.googleapis.com/css2?family=Noto+Sans+KR') && str_contains($r['head'], 'font-src https://fonts.gstatic.com') && str_contains($r['head'], "style-src 'self' https://fonts.googleapis.com"), '고른 웹폰트와 그 주소만 CSP 에 열림');
ok(!str_contains($r['head'], 'jsdelivr'), '고르지 않은 글꼴 주소는 열리지 않음');
$r = $A->get('/auth/admin/settings');
ok(substr_count($r['body'], 'name="font"') === 9 && str_contains($r['head'], 'cdn.jsdelivr.net'), '설정 화면은 모든 글꼴을 미리 보여 줌');
$r = $A->submit('/auth/admin/settings', '/auth/admin/settings', $siteForm('church') + ['font' => 'evil.example/x.css']);
ok(pdo()->query("SELECT v FROM au_settings WHERE k = 'font'")->fetchColumn() === '"noto-sans-kr"', '목록에 없는 글꼴 값은 무시됨');
$r = $A->submit('/auth/admin/settings', '/auth/admin/settings', $siteForm('church') + ['font' => '']);
ok(!str_contains($g->get('/auth/login')['head'], 'fonts.googleapis.com'), '기기 기본 글꼴로 되돌림');

section('10-1d. 점검 보완 (0.7.0)');
pdo()->exec("UPDATE au_sessions SET reauth_at = NOW(), l2_active_at = NOW() WHERE account_id IN ($Aid, $Uid)");
$Oid = accountId('office');
$kimWasManager = (int)pdo()->query("SELECT is_account_manager FROM au_accounts WHERE id = $Uid")->fetchColumn();

// 사이트 주소: 메일 링크는 저장한 주소만 쓴다
$r = $A->submit('/auth/admin/settings', '/auth/admin/settings', $siteForm('church') + ['site_url' => 'http://evil.example']);
ok(str_contains($r['body'], 'https:// 로 시작하는 주소') , '사이트 주소는 https 주소만 받음');
$setv = fn(string $k) => json_decode((string)pdo()->query("SELECT v FROM au_settings WHERE k = '$k'")->fetchColumn(), true);
$r = $A->submit('/auth/admin/settings', '/auth/admin/settings', $siteForm('church') + ['site_url' => 'https://auth.example.org/']);
ok($setv('site_url') === 'https://auth.example.org', '사이트 주소를 저장함 (끝 슬래시 뺌)', $r['body']);
pdo()->exec("UPDATE au_accounts SET email = 'kim@example.org', verified_email = 'kim@example.org' WHERE id = $Uid");
pdo()->exec("INSERT INTO au_settings (k, v) VALUES ('mail_driver', '\"mail\"'), ('mail_from', '\"no-reply@example.org\"') ON DUPLICATE KEY UPDATE v = VALUES(v)");
pdo()->exec("DELETE FROM au_email_tokens");
pdo()->exec("DELETE FROM au_attempts");
$secretKey = (require $WWW . '/auth/data/config.php')['secret'];
// 보내는 사이트 주소(Host)를 바꿔 요청한다. curl 은 Host 머리글을 바꾸면 쿠키를 보내지 않으므로 쿠키 머리글을 직접 붙인다.
$cookieHeader = function (Browser $b): string {
    $jar = (new ReflectionProperty(Browser::class, 'jar'))->getValue($b);
    $out = [];
    foreach (file($jar, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $line = preg_replace('/^#HttpOnly_/', '', $line);
        if ($line === '' || $line[0] === '#') continue;
        $f = explode("	", $line);
        if (count($f) >= 7) $out[] = $f[5] . '=' . $f[6];
    }
    return 'Cookie: ' . implode('; ', $out);
};
$fh = new Browser('forgot-host');
$ck = bin2hex(random_bytes(32));
$csrf = hash_hmac('sha256', 'csrf|' . $ck, $secretKey);
$hostHdr = fn(string $host) => ['Host: ' . $host, 'X-Forwarded-Proto: https', 'Cookie: au_csrf=' . $ck];
$r = $fh->req('POST', '/auth/forgot', ['email' => 'kim@example.org', 'csrf' => $csrf], $hostHdr('evil.example'));
ok((int)pdo()->query("SELECT COUNT(*) FROM au_email_tokens WHERE kind = 'reset' AND account_id = $Uid")->fetchColumn() === 1, '저장한 주소가 있으면 재설정 메일을 만든다 (링크는 저장한 주소)', $r['status'] . ' ' . substr(strip_tags($r['body']), 0, 300));
pdo()->exec("DELETE FROM au_settings WHERE k = 'site_url'");
pdo()->exec("DELETE FROM au_email_tokens");
pdo()->exec("DELETE FROM au_attempts");
$fh->req('POST', '/auth/forgot', ['email' => 'kim@example.org', 'csrf' => $csrf], $hostHdr('evil.example'));
ok((int)pdo()->query("SELECT COUNT(*) FROM au_email_tokens WHERE account_id = $Uid")->fetchColumn() === 0, '저장한 주소가 없으면 요청에 실려 온 주소를 믿지 않고 메일을 만들지 않음');
// 로그 정리: 1MB 가 넘으면 하나만 남기고 새로 시작
$logFile = $WWW . '/auth/data/app.log';
file_put_contents($logFile, str_repeat("x\n", 600000));
pdo()->exec("DELETE FROM au_attempts");
$fh->req('POST', '/auth/forgot', ['email' => 'kim@example.org', 'csrf' => $csrf], ['Host: 127.0.0.1:' . $PORT, 'Cookie: au_csrf=' . $ck]);
clearstatcache();
ok(is_file($logFile . '.1') && (!is_file($logFile) || filesize($logFile) < 100000), 'app.log 가 1MB 가 넘으면 이전 기록 하나만 남기고 새로 시작');
@unlink($logFile . '.1');
@unlink($logFile);
pdo()->exec("DELETE FROM au_settings WHERE k IN ('mail_driver', 'mail_from')");
pdo()->exec("UPDATE au_accounts SET email = '', verified_email = NULL WHERE id = $Uid");
pdo()->exec("DELETE FROM au_email_tokens");
// 관리 화면을 열면 https 로 열었을 때만 주소를 기억한다 (http 로 연 시험에서는 비어 있어야 함)
$A->get('/auth/admin/accounts');
ok(pdo()->query("SELECT COUNT(*) FROM au_settings WHERE k = 'site_url'")->fetchColumn() == 0, 'http 로 연 화면의 주소는 기억하지 않음');
$A->req('GET', '/auth/admin/accounts', null, ['Host: auth.example.net', 'X-Forwarded-Proto: https', $cookieHeader($A)]);
ok($setv('site_url') === 'https://auth.example.net', '최고관리자가 https 로 처음 연 관리 화면의 주소를 기억함');
pdo()->exec("DELETE FROM au_settings WHERE k = 'site_url'");

// 방문 기록 스크립트: 설정에서 켠 경우에만 불러오고, 그때만 같은 사이트로 보낼 수 있게 허용
$g = new Browser('stats-guest');
$r = $g->get('/auth/login');
ok(!str_contains($r['body'], '/stats/') && !str_contains($r['head'], 'connect-src'), '기본은 방문 기록 스크립트를 부르지 않고 연결 허용도 없음');
$r = $A->submit('/auth/admin/settings', '/auth/admin/settings', $siteForm('church') + ['stats_script' => 'https://evil.example/t.js']);
ok(str_contains($r['body'], '.js 경로만'), '방문 기록 스크립트는 이 사이트 안의 .js 경로만 받음');
$A->submit('/auth/admin/settings', '/auth/admin/settings', $siteForm('church') + ['stats_script' => '/stats/t.js']);
$r = $g->get('/auth/login');
ok(str_contains($r['body'], '<script src="/stats/t.js" defer>') && str_contains($r['head'], "connect-src 'self'"), '설정하면 불러오고 같은 사이트로 보내기를 허용');
$A->submit('/auth/admin/settings', '/auth/admin/settings', $siteForm('church'));

// 임시 비밀번호: 프로그램 책임자는 최고관리자만
pdo()->exec("UPDATE au_accounts SET is_account_manager = 1 WHERE id = $Uid");
pdo()->exec("INSERT INTO au_grants (account_id, app_code, status, is_manager) VALUES ($Oid, 'open1', 'active', 1) ON DUPLICATE KEY UPDATE status = 'active', is_manager = 1");
$r = $U->submit("/auth/admin/account?id=$Oid", "/auth/admin/account?id=$Oid", ['act' => 'temp_password']);
ok(str_contains($r['body'], '최고관리자만 발급') && (int)pdo()->query("SELECT must_change_password FROM au_accounts WHERE id = $Oid")->fetchColumn() === 0, '계정 담당은 프로그램 책임자의 임시 비밀번호를 발급할 수 없음');
pdo()->exec("UPDATE au_grants SET is_manager = 0 WHERE account_id = $Oid AND app_code = 'open1'");
$r = $U->submit("/auth/admin/account?id=$Oid", "/auth/admin/account?id=$Oid", ['act' => 'temp_password']);
ok((int)pdo()->query("SELECT must_change_password FROM au_accounts WHERE id = $Oid")->fetchColumn() === 1, '책임자가 아닌 계정에는 계정 담당도 발급할 수 있음', $r['body']);
pdo()->exec("UPDATE au_accounts SET must_change_password = 0, password_hash = " . pdo()->quote(password_hash('office-pass-1', PASSWORD_DEFAULT)) . " WHERE id = $Oid");
pdo()->exec("DELETE FROM au_grants WHERE account_id = $Oid AND app_code = 'open1'");
pdo()->exec("UPDATE au_accounts SET is_account_manager = $kimWasManager WHERE id = $Uid");

// 로그인 잠금: 남이 일부러 틀려서 본인을 막지 못한다 (같은 아이디를 같은 곳에서 5번, 아이디 전체로는 25번)
pdo()->exec("DELETE FROM au_attempts");
for ($i = 0; $i < 24; $i++) pdo()->exec("INSERT INTO au_attempts (kind, login_id, ip) VALUES ('login', 'office', '9.9.9.9')");
$L = new Browser('lock-owner');
$r = $L->submit('/auth/login', '/auth/login', ['act' => 'login', 'login_id' => 'office', 'password' => 'office-pass-1']);
ok($r['status'] === 303 && !str_contains($r['body'], '여러 번'), '다른 곳에서 24번 틀려도 본인은 로그인할 수 있음', $r['body']);
for ($i = 0; $i < 25; $i++) pdo()->exec("INSERT INTO au_attempts (kind, login_id, ip) VALUES ('login', 'office', '9.9.9.9')");
$L2 = new Browser('lock-owner2');
$r = $L2->submit('/auth/login', '/auth/login', ['act' => 'login', 'login_id' => 'office', 'password' => 'office-pass-1']);
ok(str_contains($r['body'], '여러 번 실패'), '여러 곳에서 25번 넘게 틀리면 아이디 전체를 잠시 막음');
pdo()->exec("DELETE FROM au_attempts");

// 비밀번호 길이: bcrypt 는 72바이트 뒤를 무시하므로 더 긴 새 비밀번호는 받지 않는다
$long = str_repeat('a', 73);
$r = (new Browser('long-pw'))->submit('/auth/signup', '/auth/signup', ['agree' => '1', 'login_id' => 'longpw', 'name' => '긴암호', 'password' => $long, 'password2' => $long]);
ok(str_contains($r['body'], '너무 깁니다') && (int)pdo()->query("SELECT COUNT(*) FROM au_accounts WHERE login_id = 'longpw'")->fetchColumn() === 0, '72바이트를 넘는 새 비밀번호는 받지 않음');
$h24 = str_repeat('가', 24);
$r = (new Browser('long-pw2'))->submit('/auth/signup', '/auth/signup', ['agree' => '1', 'login_id' => 'ko24', 'name' => '한글암호', 'password' => $h24, 'password2' => $h24]);
ok((int)pdo()->query("SELECT COUNT(*) FROM au_accounts WHERE login_id = 'ko24'")->fetchColumn() === 1, '한글 24자(72바이트)는 받음', $r['body']);
pdo()->exec("DELETE FROM au_accounts WHERE login_id = 'ko24'");

// 사이트 종류별 문구: 교회가 아니면 '교인' 대신 '구성원'
$A->submit('/auth/admin/settings', '/auth/admin/settings', $siteForm('company'));
$r = $A->get("/auth/admin/account?id=$Uid");
ok(str_contains($r['body'], '구성원 확인') && !str_contains($r['body'], '교인 확인'), '회사 사이트의 계정 화면에는 "구성원 확인"');
$r = $A->get('/auth/admin/settings');
ok(str_contains($r['body'], 'type="checkbox" name="demo_confirm"') && !str_contains($r['body'], 'type="hidden" name="demo_confirm"'), '개인이 아닌 사이트의 체험 계정 켜기는 확인 칸을 직접 골라야 함');
$A->submit('/auth/admin/settings', '/auth/admin/settings', $siteForm('church'));
$r = $A->get("/auth/admin/account?id=$Uid");
ok(str_contains($r['body'], '교인 확인'), '교회 사이트의 계정 화면에는 "교인 확인"');

// 한 교인은 한 계정에만: DB 에서도 막는다
try {
    pdo()->exec("UPDATE au_accounts SET person_id = '$P1' WHERE id = $Uid");
    pdo()->exec("UPDATE au_accounts SET person_id = '$P1' WHERE id = $Oid");
    $dupe = false;
} catch (PDOException $e) {
    $dupe = $e->getCode() === '23000';
}
ok($dupe, '같은 교인을 두 계정에 연결하면 DB 가 거절함');
pdo()->exec("UPDATE au_accounts SET person_id = NULL WHERE id = $Uid");
pdo()->exec("UPDATE au_accounts SET person_id = '$P2' WHERE id = $Oid");

// 새 버전 마무리: 구조가 옛것이면 로그인과 /update 만 열리고, 최고관리자가 적용한다. 설치 화면은 아무것도 바꾸지 않는다.
pdo()->exec("ALTER TABLE au_accounts DROP INDEX uniq_person");
pdo()->exec("UPDATE au_accounts SET person_id = '$P1' WHERE id IN ($Uid, $Aid)");
pdo()->exec("UPDATE au_meta SET v = '4' WHERE k = 'schema_version'");
$r = $g->get('/auth/');
ok($r['status'] === 503 && str_contains($r['body'], '새 버전 마무리'), '구조가 옛것이면 첫 화면은 "새 버전 마무리" 안내');
ok($g->get('/auth/login')['status'] === 200, '그래도 로그인 화면은 열림');
$r = $g->get('/auth/install/');
ok((int)pdo()->query("SELECT v FROM au_meta WHERE k = 'schema_version'")->fetchColumn() === 4 && str_contains($r['body'], '이미 설치되어'), '설치 화면을 열어도 구조는 바뀌지 않음');
ok($g->get('/auth/update')['status'] === 303, '로그인하지 않으면 /update 는 로그인으로 보냄');
ok(str_contains($U->get('/auth/update')['body'], '최고관리자만'), '최고관리자가 아니면 /update 를 열 수 없음');
$r = $A->get('/auth/update');
ok($r['status'] === 200 && str_contains($r['body'], '새 버전 적용'), '최고관리자는 /update 에서 적용 단추를 봄', substr(strip_tags($r['body']), 0, 200));
$r = $A->submit('/auth/update', '/auth/update', []);
ok((int)pdo()->query("SELECT v FROM au_meta WHERE k = 'schema_version'")->fetchColumn() === 5, '적용하면 구조 번호가 올라감', $r['body']);
ok((int)pdo()->query("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'au_accounts' AND INDEX_NAME = 'uniq_person'")->fetchColumn() > 0, '교인 연결 유일 키가 생김');
$older = min($Aid, $Uid);
$newer = max($Aid, $Uid);
ok(pdo()->query("SELECT person_id FROM au_accounts WHERE id = $older")->fetchColumn() === $P1 && pdo()->query("SELECT person_id FROM au_accounts WHERE id = $newer")->fetchColumn() === null, '겹쳐 있던 연결은 먼저 만든 계정만 남기고 풀림');
ok((int)pdo()->query("SELECT COUNT(*) FROM au_audit_log WHERE action = 'person_link' AND detail = '중복 연결 해제'")->fetchColumn() === 1, '풀린 연결은 기록에 남음');
ok($g->get('/auth/')['status'] !== 503, '적용한 뒤에는 다시 열림');
ok(str_contains($A->get('/auth/update')['body'], '최신 상태'), '다시 열면 "최신 상태"');
pdo()->exec("UPDATE au_accounts SET person_id = NULL WHERE id = $Uid");
// 구조 변경이 없는 새 버전: 기록된 버전만 저절로 맞춘다
pdo()->exec("UPDATE au_meta SET v = '\"0.0.1\"' WHERE k = 'version'");
$g->get('/auth/login');
ok(pdo()->query("SELECT v FROM au_meta WHERE k = 'version'")->fetchColumn() === '"0.8.0"', '구조 변경이 없는 새 버전은 기록된 버전만 저절로 맞춤');

section('10-2. 로그인 표시');
$W = new Browser('who');
$csrf = preg_match('/name="csrf" value="([^"]+)"/', $W->get('/auth/login')['body'], $mw) ? $mw[1] : '';
$r = $W->req('POST', '/auth/login', ['act' => 'login', 'login_id' => 'admin', 'password' => 'admin-pass-1', 'csrf' => $csrf]);
$sid = (int)pdo()->query("SELECT id FROM au_sessions WHERE account_id = $Aid ORDER BY id DESC LIMIT 1")->fetchColumn();
$secret = (require $WWW . '/auth/data/config.php')['secret'];
$jar = (new ReflectionProperty(Browser::class, 'jar'))->getValue($W);
$who = hash_hmac('sha256', 'who|' . $sid, $secret);
ok($r['status'] === 303 && str_contains((string)file_get_contents($jar), "	/	") && str_contains((string)file_get_contents($jar), "au_who	$who"), '로그인하면 사이트 전체에 지금 세션의 표시가 생김', file_get_contents($jar));
$W->submit('/auth/', '/auth/logout', []);
ok(!str_contains((string)file_get_contents($jar), "au_who	$who"), '로그아웃하면 표시가 지워짐', file_get_contents($jar));

section('11. 화면');
pdo()->exec("UPDATE au_sessions SET reauth_at = NOW(), l2_active_at = NOW() WHERE account_id = $Aid");
foreach (['/auth/', '/auth/me', '/auth/password', '/auth/admin/accounts', '/auth/admin/accounts?f=member', '/auth/admin/accounts?f=grant&q=' . rawurlencode('김'), '/auth/admin/accounts?f=staff',
    "/auth/admin/account?id=$Uid", '/auth/admin/apps', '/auth/admin/settings', '/auth/admin/log', "/auth/admin/log?id=$Uid&a=login", '/auth/forgot', '/auth/nope'] as $p) {
    $r = $A->get($p);
    ok(in_array($r['status'], [200, 404], true) && str_contains($r['body'], '</main>'), "열림: $p ({$r['status']})", $r['body']);
}
$r = $A->submit('/auth/admin/apps', '/auth/admin/apps', ['app' => 'open1', 'required_level' => '1', 'signup_mode' => 'open', 'sort_order' => '5', 'enabled' => '1']);
ok($r['status'] === 303, '프로그램 설정 저장', $r['body']);
$r = $A->submit('/auth/admin/apps', '/auth/admin/apps', ['app' => 'demo', 'required_level' => '2', 'signup_mode' => 'approval', 'sort_order' => '1']);
ok((int)pdo()->query("SELECT enabled FROM au_apps WHERE code = 'demo'")->fetchColumn() === 0, '프로그램 사용 끄기');
$K = new Browser('kim-again');
$K->submit('/auth/login', '/auth/login', ['act' => 'login', 'login_id' => 'kim', 'password' => 'kim-pass-33']);
$r = $K->enter('/app/');
ok(str_contains($r['body'], '사용하지 않도록'), '꺼진 프로그램에는 들어갈 수 없음', $r['body']);
$r = $A->submit('/auth/admin/settings', '/auth/admin/settings', ['act' => 'save', 'site_name' => '시험교회2', 'signup_enabled' => '', 'password_min' => '10', 'remember_days' => '30', 'session_idle_hours' => '12', 'level2_hours' => '8', 'level2_idle_minutes' => '30', 'mail_driver' => 'off', 'mail_from' => '', 'mail_daily_limit' => '400']);
ok($r['status'] === 303, '사이트 설정 저장', $r['body']);
ok(str_contains((new Browser('guest'))->get('/auth/signup')['body'], '가입을 받지 않습니다'), '가입 끄기가 반영됨');
$r = $K->submit('/auth/me', '/auth/me', ['act' => 'profile', 'name' => '김교인', 'phone' => '010-0000-0000', 'email' => 'kim@example.com']);
ok(str_contains($r['body'], '지금 비밀번호를 입력') && pdo()->query("SELECT email FROM au_accounts WHERE id = $Uid")->fetchColumn() !== 'kim@example.com', '이메일을 바꾸려면 비밀번호를 다시 확인해야 함');
$r = $K->submit('/auth/me', '/auth/me', ['act' => 'profile', 'name' => '김교인', 'phone' => '010-0000-0000', 'email' => 'kim@example.com', 'current' => 'kim-pass-33']);
ok($r['status'] === 303 && pdo()->query("SELECT email FROM au_accounts WHERE id = $Uid")->fetchColumn() === 'kim@example.com', '내 정보 저장');
$r = $K->submit('/auth/me', '/auth/me', ['act' => 'profile', 'name' => '김교인2', 'phone' => '010-0000-0000', 'email' => 'kim@example.com']);
ok($r['status'] === 303 && pdo()->query("SELECT name FROM au_accounts WHERE id = $Uid")->fetchColumn() === '김교인2', '이메일을 그대로 두면 비밀번호 없이 저장');
$r = $K->submit('/auth/me', '/auth/me', ['act' => 'others_out']);
ok($r['status'] === 303, '다른 기기 로그아웃');

// ---------- 12. 점검 보완 (0.8.0) ----------
section('12. 점검 보완 (0.8.0)');
$set = function (string $k, mixed $v): void { pdo()->prepare('INSERT INTO au_settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)')->execute([$k, json_encode($v)]); };
$one = fn(string $sql) => pdo()->query($sql)->fetchColumn();
$mk = function (string $login, string $name, string $pw, array $more = []): int {
    pdo()->prepare("INSERT INTO au_accounts (login_id, password_hash, name, member_status, password_changed_at) VALUES (?, ?, ?, 'verified', NOW())")->execute([$login, password_hash($pw, PASSWORD_DEFAULT), $name]);
    $id = (int)pdo()->lastInsertId();
    foreach ($more as $k => $v) pdo()->prepare("UPDATE au_accounts SET $k = ? WHERE id = ?")->execute([$v, $id]);
    return $id;
};
$in = function (string $login, string $pw): Browser {
    $b = new Browser($login);
    $b->submit('/auth/login', '/auth/login', ['act' => 'login', 'login_id' => $login, 'password' => $pw]);
    return $b;
};
pdo()->exec('DELETE FROM au_attempts');
pdo()->exec("UPDATE au_apps SET signup_mode = 'approval', enabled = 1 WHERE code = 'demo'");
pdo()->exec("UPDATE au_apps SET signup_mode = 'open', enabled = 1 WHERE code = 'open1'");
$set('site_kind', 'church');
$bossId = $mk('boss8', '새관리', 'boss-pass-8', ['is_super' => 1]);
$S8 = $in('boss8', 'boss-pass-8');
$v8 = $mk('vera8', '나믿음', 'vera-pass-8');
$page = "/auth/admin/account?id=$v8";

preg_match('/<title>(.*?)<\/title>/', $S8->get($page)['body'], $m);
ok($m !== [] && !str_contains($m[1], '나믿음'), '계정 화면 제목에 이름이 없음 (방문 기록에 남지 않게)', $m[1] ?? '');
ok(!str_contains($S8->get('/auth/login')['body'] . $S8->get('/auth/')['body'], 'user-scalable'), '화면 확대를 막지 않음');

// 초대: 만든 사람이 정지되면 통하지 않는다
$mgr8 = $mk('mgr8', '김책임', 'mgr8-pass-8');
pdo()->exec("INSERT INTO au_grants (account_id, app_code, status, is_manager) VALUES ($mgr8, 'demo', 'active', 1)");
$ra8 = new RajuAuthClient(pdo(), ['app' => 'demo', 'prefix' => 'au_', 'auth_url' => '/auth']);
$inv8 = $ra8->createInvite($mgr8, [], 7, 5, '메모');
$g8 = new Browser('g8');
ok(str_contains($g8->get($inv8['url'])['body'], '처음이면 가입하고'), '쓰는 사람이 만든 초대는 열림');
$S8->submit("/auth/admin/account?id=$mgr8", "/auth/admin/account?id=$mgr8", ['act' => 'suspend']);
ok(str_contains($g8->get($inv8['url'])['body'], '초대 링크를 쓸 수 없습니다'), '만든 사람이 정지되면 초대도 통하지 않음');

// 사용을 끈 프로그램
pdo()->exec("UPDATE au_apps SET enabled = 0 WHERE code = 'demo'");
$r = $S8->submit('/auth/admin/apps', '/auth/admin/apps', ['act' => 'invite_create', 'app' => 'demo', 'days' => 7, 'max_uses' => 1, 'note' => '']);
ok($r['status'] === 200 && str_contains($r['body'], '사용을 꺼 둔 프로그램'), '사용을 끈 프로그램의 초대는 오류 대신 안내', (string)$r['status']);
pdo()->exec("UPDATE au_apps SET enabled = 1 WHERE code = 'demo'");
ok(str_contains($S8->get('/auth/admin/apps')['body'], '초대받는 사람에게도 보입니다'), '초대 메모가 받는 사람에게 보인다는 안내');

// 본인 전용: 껐다가 다시 켤 수 있고, 유일한 책임자의 계정을 지우면 지운 최고관리자가 넘겨받는다
$set('site_kind', 'personal');
$f8 = ['app' => 'demo', 'required_level' => 2, 'signup_mode' => 'private', 'sort_order' => 1];
$S8->submit('/auth/admin/apps', '/auth/admin/apps', $f8 + ['enabled' => 1]);
$S8->submit('/auth/admin/apps', '/auth/admin/apps', $f8);
ok((int)$one("SELECT enabled FROM au_apps WHERE code = 'demo'") === 0 && str_contains($S8->get('/auth/admin/apps')['body'], '시험 업무'), '본인 전용의 사용을 꺼도 책임자에게 보임');
$S8->submit('/auth/admin/apps', '/auth/admin/apps', $f8 + ['enabled' => 1]);
ok((int)$one("SELECT enabled FROM au_apps WHERE code = 'demo'") === 1, '본인 전용을 다시 켤 수 있음');
$T8id = $mk('boss9', '다른관리', 'boss-pass-9', ['is_super' => 1]);
$T8 = $in('boss9', 'boss-pass-9');
ok(!str_contains($T8->get('/auth/admin/apps')['body'], '시험 업무'), '다른 최고관리자에게는 본인 전용이 보이지 않음');
pdo()->exec("UPDATE au_accounts SET status = 'suspended' WHERE id = $bossId");
ok(!str_contains($T8->get('/auth/admin/apps')['body'], '시험 업무'), '책임자가 정지된 동안에도 보이지 않음');
$T8->submit("/auth/admin/account?id=$bossId", "/auth/admin/account?id=$bossId", ['act' => 'delete']);
ok(str_contains($T8->get('/auth/admin/apps')['body'], '시험 업무'), '책임자 계정을 삭제한 최고관리자가 넘겨받음');
$S8 = $T8;
pdo()->exec("UPDATE au_apps SET signup_mode = 'approval' WHERE code = 'demo'");
$set('site_kind', 'church');

// 최고관리자에게는 듣지 않는 정지 버튼을 보이지 않고, 보내도 거절
$sup = $mk('sup8', '또관리', 'sup8-pass-8', ['is_super' => 1]);
$r = $S8->get("/auth/admin/account?id=$sup");
ok(!str_contains($r['body'], 'value="grant_suspend"') && str_contains($S8->get($page)['body'], 'value="grant_suspend"'), '최고관리자에게는 사용 정지 버튼이 없음');
$r = $S8->submit("/auth/admin/account?id=$sup", "/auth/admin/account?id=$sup", ['act' => 'grant_suspend', 'app' => 'demo']);
ok(str_contains($r['body'], '먼저 최고관리자를 해제'), '최고관리자의 사용 정지는 이유를 알리고 거절');

// 설정: 저장하지 못하면 적은 값이 남는다
$r = $S8->submit('/auth/admin/settings', '/auth/admin/settings', ['act' => 'save', 'site_name' => '새로적은이름', 'site_url' => 'ftp://bad', 'password_min' => '9']);
ok(str_contains($r['body'], 'notice err') && str_contains($r['body'], '새로적은이름') && str_contains($r['body'], 'ftp://bad') && $one("SELECT v FROM au_settings WHERE k = 'site_name'") !== json_encode('새로적은이름', JSON_UNESCAPED_UNICODE), '저장에 실패해도 적은 값이 화면에 남음');

// 메일: 재설정 링크는 대소문자를 다르게 적어도 쓸 수 있고, 확인 메일은 자주 보내지 못한다
$set('mail_driver', 'mail');
$set('mail_from', 'no-reply@example.com');
$set('site_url', 'https://example.com');
pdo()->exec("UPDATE au_accounts SET email = 'vera@example.com', verified_email = 'vera@example.com' WHERE id = $v8");
(new Browser('f8'))->submit('/auth/forgot', '/auth/forgot', ['email' => 'Vera@Example.com']);
$tk = str_repeat('k', 43);
pdo()->prepare("UPDATE au_email_tokens SET token_hash = ? WHERE kind = 'reset' AND account_id = ?")->execute([hash('sha256', $tk), $v8]);
ok(str_contains((new Browser('f9'))->get("/auth/reset?t=$tk")['body'], '새 비밀번호 정하기'), '이메일 대소문자를 다르게 적어도 재설정 링크가 열림');
$V8 = $in('vera8', 'vera-pass-8');
for ($i = 0; $i < 5; $i++) $r = $V8->submit('/auth/me', '/auth/me', ['act' => 'profile', 'name' => '나믿음', 'phone' => '', 'email' => "v$i@example.com", 'current' => 'vera-pass-8']);
ok((int)$one("SELECT COUNT(*) FROM au_email_tokens WHERE kind = 'verify' AND account_id = $v8") === 3 && str_contains($r['body'], '너무 자주'), '이메일을 바꿔 가며 확인 메일을 계속 보내지 못함 (한 시간에 3번)');
$set('mail_driver', 'off');
$lines = array_filter(explode("\n", (string)@file_get_contents($WWW . '/auth/data/app.log')), fn($l) => $l !== '' && !str_contains($l, 'mail: send failed'));
if (!$lines) @unlink($WWW . '/auth/data/app.log'); // 내 컴퓨터에는 메일 서버가 없어 남는 기록

// 임시 비밀번호 기한
$tmp8 = $mk('temp8', '임시', 'temp-pass-8', ['must_change_password' => 1]);
pdo()->exec("UPDATE au_accounts SET password_changed_at = NOW() - INTERVAL 8 DAY WHERE id = $tmp8");
$t8 = new Browser('t8');
$r = $t8->submit('/auth/login', '/auth/login', ['act' => 'login', 'login_id' => 'temp8', 'password' => 'temp-pass-8']);
ok($r['status'] === 200 && str_contains($r['body'], '기한(7일)'), '8일 지난 임시 비밀번호로는 로그인할 수 없음');
pdo()->exec("UPDATE au_accounts SET password_changed_at = NOW() - INTERVAL 6 DAY WHERE id = $tmp8");
ok($t8->submit('/auth/login', '/auth/login', ['act' => 'login', 'login_id' => 'temp8', 'password' => 'temp-pass-8'])['status'] === 303, '기한 안이면 로그인됨');

// 체험 계정에는 다른 체험자의 접속 기록이 보이지 않는다
$S8->submit('/auth/admin/settings', '/auth/admin/settings', ['act' => 'demo_on', 'demo_confirm' => '1']);
$d8 = $in('demo', '1234');
pdo()->exec("UPDATE au_sessions SET ip = '203.0.113.77' WHERE account_id = " . accountId('demo'));
$r = $d8->get('/auth/me');
ok($r['status'] === 200 && !str_contains($r['body'], '203.0.113.77') && !str_contains($r['body'], '탈퇴 신청'), '체험 계정에는 접속 기록과 탈퇴가 보이지 않음');
for ($i = 0; $i < 21; $i++) $r = $d8->get('/auth/login?app=open1&return=/app2/&silent=1');
ok($r['status'] === 303 && $r['location'] === '/app2/', '조용한 입장은 횟수를 넘어도 화면 없이 돌아감', $r['location']);

// 탈퇴 신청과 삭제
pdo()->exec("INSERT IGNORE INTO au_grants (account_id, app_code, status) VALUES ($v8, 'demo', 'active')");
$r = $S8->submit($page, $page, ['act' => 'delete']);
ok(str_contains($r['body'], '먼저 정지'), '사용 중인 계정은 바로 지울 수 없음');
pdo()->exec('DELETE FROM au_attempts');
$r = $V8->submit('/auth/me', '/auth/me', ['act' => 'withdraw', 'withdraw_pw' => 'wrong']);
ok($one("SELECT status FROM au_accounts WHERE id = $v8") === 'active', '비밀번호가 틀리면 탈퇴되지 않음');
$r = $V8->submit('/auth/me', '/auth/me', ['act' => 'withdraw', 'withdraw_pw' => 'vera-pass-8']);
ok($one("SELECT status FROM au_accounts WHERE id = $v8") === 'withdrawn' && $V8->get('/auth/')['status'] === 303, '탈퇴를 신청하면 바로 로그아웃');
$r = $V8->submit('/auth/login', '/auth/login', ['act' => 'login', 'login_id' => 'vera8', 'password' => 'vera-pass-8']);
ok($r['status'] === 200 && str_contains($r['body'], '탈퇴를 신청한 계정'), '탈퇴를 신청한 계정은 로그인할 수 없음');
ok(str_contains($S8->get('/auth/admin/accounts?f=withdrawn')['body'], '나믿음'), '관리 화면의 탈퇴 신청 목록에 보임');
pdo()->exec("INSERT INTO au_audit_log (actor_id, actor_name, target_id, action, detail, ip) VALUES ($v8, '나믿음', $v8, 'login', '', '203.0.113.5'), (1, '관리자', $v8, 'person_link', '교인 나믿음', '203.0.113.6')");
$r = $S8->submit($page, $page, ['act' => 'delete']);
$row = pdo()->query("SELECT * FROM au_accounts WHERE id = $v8")->fetch();
ok($r['status'] === 303 && $row['login_id'] === "deleted:$v8" && $row['phone'] . $row['email'] . $row['note'] === '' && $row['person_id'] === null, '삭제하면 개인정보가 지워지고 번호만 남음', json_encode($row, JSON_UNESCAPED_UNICODE));
ok((int)$one("SELECT (SELECT COUNT(*) FROM au_grants WHERE account_id = $v8) + (SELECT COUNT(*) FROM au_sessions WHERE account_id = $v8) + (SELECT COUNT(*) FROM au_email_tokens WHERE account_id = $v8)") === 0, '허가·로그인·메일 요청도 지워짐');
ok((int)$one("SELECT COUNT(*) FROM au_audit_log WHERE actor_name = '나믿음' OR detail LIKE '%나믿음%' OR ip = '203.0.113.5'") === 0, '기록 속 이름과 IP 도 지워짐');
ok($ra8->names([$v8])[$v8] === '(삭제된 계정)' && !str_contains($S8->get('/auth/admin/accounts')['body'], '(삭제된 계정)'), '프로그램에는 이름 대신 (삭제된 계정), 목록에는 없음');
$r = $S8->submit("/auth/admin/accounts", $page, ['act' => 'activate']);
ok($one("SELECT status FROM au_accounts WHERE id = $v8") === 'withdrawn' && str_contains($S8->get($page)['body'], '삭제한 계정입니다'), '삭제한 계정은 되살릴 수 없음');

// 오래된 기록 정리, 교적 가져오기, 구조 변경 잠금: 서버 코드를 따로 불러 확인
$lib = function (string $code) use ($WWW): string {
    $f = tempnam(sys_get_temp_dir(), 'aut');
    file_put_contents($f, '<?php require ' . var_export($WWW . '/auth/lib/bootstrap.php', true) . '; ' . $code);
    $o = (string)shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($f));
    unlink($f);
    return $o;
};
pdo()->exec("INSERT INTO au_audit_log (action, detail, created_at) VALUES ('login', 'old8', NOW() - INTERVAL 13 MONTH), ('login', 'new8', NOW() - INTERVAL 11 MONTH), ('super_set', 'keep8', NOW() - INTERVAL 13 MONTH)");
$lib('purge_old_records();');
ok(implode(',', pdo()->query("SELECT detail FROM au_audit_log WHERE detail IN ('old8','new8','keep8') ORDER BY detail")->fetchAll(PDO::FETCH_COLUMN)) === 'keep8,new8', '접속 기록은 1년 뒤 정리하고 권한 변경 기록은 남김');
pdo()->exec("INSERT INTO cm_users (login_id, password_hash, name, person_id, status) VALUES ('dup8', 'x', '이집사', '$P2', '사용')");
$o = $lib("db()->exec('CREATE TABLE zz_accounts LIKE au_accounts'); echo cm_import_users(db(), 'zz_', 'cm_');");
ok((int)$o === 5 && (int)$one("SELECT COUNT(*) FROM zz_accounts WHERE person_id = '$P2'") === 1, '교적에서 한 교인에 계정이 둘이어도 가져오기가 됨 (먼저 만든 계정에만 연결)', $o);
pdo()->query("SELECT GET_LOCK('raju-auth-migrate-au_', 1)")->fetchAll();
$o = $lib("try { run_migrations(db(), 'au_', AU_ROOT . '/migrations'); echo 'ran'; } catch (RuntimeException) { echo 'locked'; }");
pdo()->query("SELECT RELEASE_LOCK('raju-auth-migrate-au_')")->fetchAll();
ok($o === 'locked', '다른 곳에서 적용 중이면 구조 변경을 겹쳐 실행하지 않음', $o);

// 기록
$n =(int)pdo()->query("SELECT COUNT(*) FROM au_audit_log WHERE action IN ('login','ticket','member_verify','grant_active','account_suspend','temp_password','password_change','logout')")->fetchColumn();
ok($n >= 8, "접속·변경 기록이 남음 ($n 건)");

// 서버 오류 기록
$err = @file_get_contents($WWW . '/auth/data/app.log') ?: '';
ok($err === '', '서버 오류 기록 없음', $err);

echo "\n통과 $pass · 실패 $fail\n";
exit($fail ? 1 : 0);
