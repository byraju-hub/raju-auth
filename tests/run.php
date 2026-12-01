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
    public function req(string $method, string $url, ?array $post = null): array
    {
        global $BASE;
        $ch = curl_init(str_starts_with($url, 'http') ? $url : $BASE . $url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 20,
        ]);
        if ($post !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
        $res = (string)curl_exec($ch);
        $hs = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $head = substr($res, 0, $hs);
        preg_match('/^Location:\s*(.+)$/mi', $head, $m);
        return ['status' => $status, 'location' => trim($m[1] ?? ''), 'body' => substr($res, $hs)];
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
$inst->submit('/auth/install/', '/auth/install/', ['act' => 'check']);
$r = $inst->submit('/auth/install/', '/auth/install/', ['act' => 'db', 'host' => $db['host'] . ':' . $db['port'], 'name' => $DBNAME, 'user' => $db['user'], 'pass' => $db['pass'], 'prefix' => 'au_']);
ok(str_contains($inst->get('/auth/install/')['body'], '<h1>교회와 최고관리자'), 'DB 연결 단계 통과', preg_match('/notice err[^>]*>(.*?)<\/div>/s', $r['body'], $mm) ? $mm[1] : $r['body']);
$r = $inst->submit('/auth/install/', '/auth/install/', ['act' => 'install', 'site' => '시험교회', 'aname' => '관리자', 'login' => 'admin', 'pw' => 'admin-pass-1', 'pw2' => 'admin-pass-1']);
ok(str_contains($r['body'], '설치가 끝났습니다'), '설치 완료', $r['body']);
ok(is_file($WWW . '/auth/data/config.php'), 'data/config.php 생김');
ok(str_contains($inst->get('/auth/install/')['body'], '이미 설치되어'), '설치 화면을 다시 열면 "이미 설치됨"');
ok((int)pdo()->query("SELECT v FROM au_meta WHERE k = 'contract_version'")->fetchColumn() === 1, '연결 규칙 버전 1 기록');
ok(RajuAuthClientDetect(), '연결 파일 detect() 가 설치를 찾음');
function RajuAuthClientDetect(): bool
{
    global $ROOT;
    require_once $ROOT . '/server/client/raju-auth-client.php';
    $d = RajuAuthClient::detect(pdo(), 'au_');
    return $d['installed'] && $d['contract'] === 1;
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

$X = new Browser('attacker');
for ($i = 0; $i < 5; $i++) $X->submit('/auth/login', '/auth/login', ['act' => 'login', 'login_id' => 'admin', 'password' => 'wrong']);
$r = $X->submit('/auth/login', '/auth/login', ['act' => 'login', 'login_id' => 'admin', 'password' => 'admin-pass-1']);
ok(str_contains($r['body'], '15분 뒤'), '다섯 번 틀리면 맞는 비밀번호도 15분 동안 막음');
pdo()->exec("DELETE FROM au_attempts");

// ---------- 3. 가입과 가입 즉시 사용 ----------
section('3. 가입');
$U = new Browser('user');
$r = $U->submit('/auth/signup', '/auth/signup', ['login_id' => 'kim', 'name' => '김교인', 'password' => 'kim-pass-11', 'password2' => 'kim-pass-11', 'member' => '1', 'email' => '']);
ok($r['status'] === 303 && str_contains($r['location'], 'm=welcome'), '가입하면 바로 로그인', $r['body']);
$r = $U->submit('/auth/signup', '/auth/signup', ['login_id' => 'KIM', 'name' => '다른', 'password' => 'x-pass-1234', 'password2' => 'x-pass-1234']);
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

// ---------- 4. 담당자 허가 프로그램 ----------
section('4. 담당자 허가');
$r = $U->enter('/app/');
ok($r['status'] === 200 && str_contains($r['body'], '교인 확인'), '교인 확인 전에는 업무 프로그램이 막히고 안내가 나옴', $r['body']);
$r = $A->submit("/auth/admin/account?id=$Uid", "/auth/admin/account?id=$Uid", ['act' => 'member_verify', 'person_id' => '123']);
ok($r['status'] === 303, '관리자가 교인 확인 (교인 번호 123)', $r['body']);
$r = $U->enter('/app/');
ok(str_contains($r['body'], '사용 신청'), '교인 확인 뒤에는 사용 신청 버튼', $r['body']);
$r = $U->submit('/auth/', '/auth/', ['act' => 'request_grant', 'app' => 'demo']);
ok(pdo()->query("SELECT status FROM au_grants WHERE account_id = $Uid AND app_code = 'demo'")->fetchColumn() === 'requested', '사용 신청 기록');
$r = $A->submit("/auth/admin/account?id=$Uid", "/auth/admin/account?id=$Uid", ['act' => 'grant_active', 'app' => 'demo']);
$r = $U->enter('/app/');
$acc = $U->json($r)['account'] ?? [];
ok($r['status'] === 200 && ($acc['person_id'] ?? 0) === 123 && $acc['member_verified'] === true && $acc['is_manager'] === false, '허가 뒤 들어감 (교인 번호와 확인 여부 전달)', $r['body']);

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

// ---------- 10. 화면이 오류 없이 열리는지 ----------
section('10. 화면');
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
ok($r['status'] === 303 && pdo()->query("SELECT email FROM au_accounts WHERE id = $Uid")->fetchColumn() === 'kim@example.com', '내 정보 저장');
$r = $K->submit('/auth/me', '/auth/me', ['act' => 'others_out']);
ok($r['status'] === 303, '다른 기기 로그아웃');

// 기록
$n =(int)pdo()->query("SELECT COUNT(*) FROM au_audit_log WHERE action IN ('login','ticket','member_verify','grant_active','account_suspend','temp_password','password_change','logout')")->fetchColumn();
ok($n >= 8, "접속·변경 기록이 남음 ($n 건)");

// 서버 오류 기록
$err = @file_get_contents($WWW . '/auth/data/app.log') ?: '';
ok($err === '', '서버 오류 기록 없음', $err);

echo "\n통과 $pass · 실패 $fail\n";
exit($fail ? 1 : 0);
