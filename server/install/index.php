<?php
declare(strict_types=1);

// 설치 화면. 브라우저에서 /auth/install/ 을 열고 DB 정보, 사이트 종류와 이름, 첫 최고관리자를 입력하면 끝난다.
// 설치 전에는 서버의 data/install-code.txt 에 적힌 확인 코드를 입력해야 시작할 수 있다(서버 파일을 만질 수 있는 사람만 설치하도록).
// 설치가 끝나면 data/config.php 가 생기고, 그 뒤로 이 화면은 아무것도 바꾸지 않는다. 새 버전의 구조 변경은 로그인한 최고관리자가 /update 에서 적용한다.

require dirname(__DIR__) . '/lib/bootstrap.php';

security_headers();
force_https();

$base = rtrim(str_replace(chr(92), '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/install/index.php'), 2)), '/');
if ($base === '.') $base = '';
session_name('au_install');
session_set_cookie_params(['lifetime' => 0, 'path' => $base . '/install/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
session_start();

function install_page(string $title, string $content, int $step = 0): never
{
    global $base;
    $steps = ['환경 점검', '데이터베이스', '사이트와 최고관리자', '완료'];
    $nav = '';
    if ($step > 0) {
        $nav = '<ol class="steps">';
        foreach ($steps as $i => $s) {
            $n = $i + 1;
            $nav .= '<li class="' . ($n < $step ? 'done' : ($n === $step ? 'on' : '')) . '"' . ($n === $step ? ' aria-current="step"' : '') . '>' . $n . '. ' . h($s) . '</li>';
        }
        $nav .= '</ol>';
    }
    echo '<!doctype html><html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no"><meta name="robots" content="noindex">'
        . '<title>' . h($title) . ' · raju-auth 설치</title><link rel="stylesheet" href="' . h($base) . '/assets/auth.css?v=' . AU_VERSION . '"></head><body class="narrow guest">'
        . '<header class="bar"><div class="bar-in"><span class="home"><span class="mark">' . icon('church') . '</span><span class="names"><span class="site">raju-auth</span><span class="sub">통합 로그인 설치</span></span></span></div></header>'
        . '<div class="wrap">' . $nav . '<main class="card solo">' . $content . '</main></div></body></html>';
    exit;
}

// ===== 이미 설치된 경우: 아무것도 바꾸지 않는다 =====
if (is_file(AU_DATA . '/config.php')) {
    install_page('이미 설치됨', '<h1>이미 설치되어 있습니다</h1><p class="sub">다시 설치하려면 서버의 <b>data/config.php</b> 를 지운 뒤 이 화면을 다시 여세요. (데이터베이스의 자료는 지워지지 않습니다.) 새 버전 파일을 올렸다면 최고관리자로 로그인해 「새 버전 마무리」를 열어 주세요.</p><p><a class="btn primary" href="' . h($base) . '/">' . icon('log-in') . '로그인 화면으로</a></p>');
}

/** 설치 확인 코드 파일. 없으면 만든다. (웹에서는 읽을 수 없는 data 폴더 안) */
function install_code(): string
{
    $f = AU_DATA . '/install-code.txt';
    $c = is_file($f) ? trim((string)@file_get_contents($f)) : '';
    if (!preg_match('/^[a-f0-9]{12}$/', $c)) {
        $c = bin2hex(random_bytes(6));
        if (@file_put_contents($f, $c . "
", LOCK_EX) === false) return '';
    }
    return $c;
}

$S = &$_SESSION['inst'];
$S ??= ['step' => 1];
$S['csrf'] ??= bin2hex(random_bytes(16));
$error = '';
$icsrf = fn() => '<input type="hidden" name="csrf" value="' . h($S['csrf']) . '">';

function checks(): array
{
    $c = [];
    $c[] = ['PHP 8.1 이상', PHP_VERSION, version_compare(PHP_VERSION, '8.1.0', '>='), true];
    foreach (['pdo_mysql' => 'PDO MySQL (데이터베이스)', 'mbstring' => 'mbstring (한글 처리)', 'openssl' => 'OpenSSL (난수·암호)'] as $e => $label) {
        $c[] = [$label, extension_loaded($e) ? '사용 가능' : '없음', extension_loaded($e), true];
    }
    $c[] = ['data 폴더에 쓰기', is_writable(AU_DATA) ? '가능' : '불가능 (폴더 권한을 707 또는 777로 바꿔 주세요)', is_writable(AU_DATA), true];
    $c[] = ['https 접속', is_https() ? '예' : '아니요 (설치 뒤 https 주소로 쓰세요)', is_https(), false];
    return $c;
}

if (is_post()) {
    if (!hash_equals($S['csrf'], (string)($_POST['csrf'] ?? ''))) {
        $error = '화면이 오래되었습니다. 새로고침한 뒤 다시 시도해 주세요.';
    } else {
        $act = (string)($_POST['act'] ?? '');
        $need = ['check' => 1, 'db' => 2, 'install' => 3];
        if (isset($need[$act]) && (int)$S['step'] !== $need[$act]) {
            $act = '';
            $error = '순서가 맞지 않습니다. 화면의 단계를 따라 진행해 주세요.';
        }
        if ($act === 'back') {
            $S['step'] = max(1, (int)$S['step'] - 1);
        } elseif ($act === 'check') {
            $code = install_code();
            if (array_filter(checks(), fn($c) => $c[3] && !$c[2])) $error = '필수 항목을 먼저 해결해 주세요.';
            elseif ($code === '') $error = '설치 확인 코드 파일(data/install-code.txt)을 만들지 못했습니다. data 폴더의 쓰기 권한을 확인해 주세요.';
            elseif (!hash_equals($code, trim((string)($_POST['code'] ?? '')))) $error = '설치 확인 코드가 맞지 않습니다. 서버의 data/install-code.txt 에 적힌 글자를 그대로 적어 주세요.';
            else $S['step'] = 2;
        } elseif ($act === 'db') {
            $d = ['host' => trim((string)($_POST['host'] ?? '')), 'name' => trim((string)($_POST['name'] ?? '')), 'user' => trim((string)($_POST['user'] ?? '')), 'pass' => (string)($_POST['pass'] ?? '')];
            $prefix = trim((string)($_POST['prefix'] ?? 'au_'));
            $S['db_form'] = ['host' => $d['host'], 'name' => $d['name'], 'user' => $d['user'], 'prefix' => $prefix];
            if ($d['host'] === '' || $d['name'] === '' || $d['user'] === '') $error = '접속 주소, 데이터베이스 이름, 아이디를 모두 입력해 주세요.';
            elseif (!valid_prefix($prefix)) $error = '앞글자는 영문 소문자로 시작하고 밑줄(_)로 끝나게 써 주세요. 예: au_';
            else {
                try {
                    $pdo = au_connect($d);
                    if (prefix_in_use($pdo, $prefix)) {
                        $error = "이 데이터베이스에 '" . h($prefix) . "' 로 시작하는 표가 이미 있습니다. 다른 앞글자를 쓰거나, 예전 설치 흔적이라면 직접 지운 뒤 다시 시도해 주세요. (기존 자료를 보호하려고 덮어쓰지 않습니다.)";
                    } else {
                        $S['db'] = $d;
                        $S['prefix'] = $prefix;
                        // 같은 DB 에 교적이 있으면 그 계정으로 시작할 수 있다 (사용 중인 교회의 업그레이드)
                        $cm = cm_import_preview($pdo, 'cm_');
                        $S['cm'] = $cm && $cm['users'] > 0 && $cm['supers'] > 0 ? $cm : null;
                        $S['step'] = 3;
                    }
                } catch (Throwable $e) {
                    $error = '데이터베이스에 연결하지 못했습니다. 입력한 정보를 다시 확인해 주세요. (' . h(preg_replace('/\s+/', ' ', mb_substr($e->getMessage(), 0, 120))) . ')';
                }
            }
        } elseif ($act === 'install') {
            $kind = (string)($_POST['kind'] ?? 'church');
            $f = ['kind' => isset(SITE_KIND_LABELS[$kind]) ? $kind : 'church', 'site' => trim((string)($_POST['site'] ?? '')), 'aname' => trim((string)($_POST['aname'] ?? '')), 'login' => trim((string)($_POST['login'] ?? ''))];
            $pw = (string)($_POST['pw'] ?? '');
            $S['admin_form'] = $f;
            $import = !empty($S['cm']) && ($_POST['mode'] ?? '') === 'import';
            if ($f['site'] === '' || mb_strlen($f['site']) > 50) $error = '사이트 이름을 입력해 주세요. (50자 이하)';
            elseif ($import) $error = '';
            elseif (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_.@\-]{2,49}$/', $f['login'])) $error = '아이디는 영문, 숫자, - _ . @ 로 3자 이상 만들어 주세요.';
            elseif ($f['aname'] === '' || mb_strlen($f['aname']) > 50) $error = '이름을 입력해 주세요.';
            elseif (mb_strlen($pw) < 8) $error = '비밀번호는 8자 이상으로 만들어 주세요.';
            elseif (strlen($pw) > 72) $error = '비밀번호가 너무 깁니다. 영문·숫자는 72자, 한글은 24자까지 쓸 수 있습니다.';
            elseif ($pw !== (string)($_POST['pw2'] ?? '')) $error = '비밀번호가 서로 일치하지 않습니다.';
            if ($error === '' && (empty($S['db']) || empty($S['prefix']))) $error = '앞 단계 입력이 사라졌습니다. 처음부터 다시 진행해 주세요.';
            if ($error === '') {
                $pdo = null;
                $created = false;
                $p = $S['prefix'];
                try {
                    $pdo = au_connect($S['db']);
                    if (prefix_in_use($pdo, $p)) throw new RuntimeException('이미 같은 앞글자의 표가 있습니다. 2단계에서 다시 시도해 주세요.');
                    $created = true;
                    run_migrations($pdo, $p, AU_ROOT . '/migrations');
                    $pdo->prepare("INSERT INTO `{$p}meta` (k, v) VALUES ('installed_at', ?)")->execute([json_encode(date('c'))]);
                    $pdo->prepare("INSERT INTO `{$p}settings` (k, v) VALUES ('site_name', ?)")->execute([json_encode($f['site'], JSON_UNESCAPED_UNICODE)]);
                    $pdo->prepare("INSERT INTO `{$p}settings` (k, v) VALUES ('site_kind', ?)")->execute([json_encode($f['kind'])]);
                    $pdo->prepare("INSERT INTO `{$p}settings` (k, v) VALUES ('cm_prefix', ?)")->execute([json_encode('cm_')]);
                    // 메일 링크에 쓸 사이트 주소 (https 로 연 설치 화면의 주소)
                    $origin = current_origin();
                    if (str_starts_with($origin, 'https://')) $pdo->prepare("INSERT INTO `{$p}settings` (k, v) VALUES ('site_url', ?)")->execute([json_encode($origin)]);
                    if ($import) {
                        // 교적 계정을 비밀번호 해시째 가져온다. 교적 최고관리자가 raju-auth 최고관리자가 된다.
                        $n = cm_import_users($pdo, $p, 'cm_');
                        $pdo->prepare("INSERT INTO `{$p}audit_log` (actor_name, action, detail, ip) VALUES ('설치', 'account_import', ?, ?)")->execute(["교적 계정 {$n}개", client_ip()]);
                    } else {
                        // 첫 최고관리자. 교인 확인도 마친 상태로 만든다.
                        $pdo->prepare("INSERT INTO `{$p}accounts` (login_id, password_hash, name, is_super, member_status, member_verified_at, password_changed_at) VALUES (?, ?, ?, 1, 'verified', NOW(), NOW())")
                            ->execute([$f['login'], password_hash($pw, PASSWORD_DEFAULT), $f['aname']]);
                        $aid = (int)$pdo->lastInsertId();
                        $pdo->prepare("INSERT INTO `{$p}audit_log` (actor_id, actor_name, target_id, action, detail, ip) VALUES (?, ?, ?, 'super_set', '설치', ?)")
                            ->execute([$aid, $f['aname'], $aid, client_ip()]);
                    }

                    // 마지막에 설정 파일을 만든다. 이 파일이 있어야 "설치됨"으로 본다.
                    $config = ['db' => $S['db'], 'prefix' => $p, 'secret' => bin2hex(random_bytes(32)), 'installed_at' => date('c')];
                    if (file_put_contents(AU_DATA . '/config.php', "<?php\nreturn " . var_export($config, true) . ";\n", LOCK_EX) === false) {
                        throw new RuntimeException('data/config.php 를 만들지 못했습니다. data 폴더의 쓰기 권한을 확인해 주세요.');
                    }
                    @chmod(AU_DATA . '/config.php', 0600);
                    @unlink(AU_DATA . '/install-code.txt');
                    $S['step'] = 4;
                } catch (Throwable $e) {
                    // 이번 시도에서 만든 표만 정리해서 처음부터 다시 할 수 있게 한다.
                    if ($pdo && $created) {
                        try {
                            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
                            foreach ($pdo->query('SHOW TABLES LIKE ' . $pdo->quote(str_replace('_', '\\_', $p) . '%'))->fetchAll(PDO::FETCH_COLUMN) as $tbl) {
                                $pdo->exec('DROP TABLE IF EXISTS `' . str_replace('`', '', $tbl) . '`');
                            }
                            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
                        } catch (Throwable) {
                        }
                    }
                    @file_put_contents(AU_DATA . '/install-error.log', date('c') . ' ' . $e->getMessage() . "\n", FILE_APPEND);
                    $error = '설치하는 중 문제가 생겼습니다: ' . h(preg_replace('/\s+/', ' ', mb_substr($e->getMessage(), 0, 200))) . ' (이번에 만든 표는 정리했습니다. 다시 시도할 수 있습니다.)';
                }
            }
        }
    }
}

$step = (int)$S['step'];
$err = $error !== '' ? notice('err', $error) : '';

if ($step === 1) {
    install_code(); // 확인 코드 파일을 미리 만들어 둔다
    $rows = '';
    $blocked = false;
    foreach (checks() as [$label, $value, $okk, $must]) {
        if ($must && !$okk) $blocked = true;
        $rows .= '<tr><td>' . h($label) . '</td><td class="' . ($okk ? 'good' : ($must ? 'bad' : 'warn')) . '">' . h((string)$value) . '</td></tr>';
    }
    install_page('환경 점검', $err . '<h1>환경을 점검합니다</h1><p class="sub">이 서버에서 raju-auth 가 동작할 수 있는지 확인합니다.</p><table class="tbl">' . $rows . '</table>'
        . '<form method="post" autocomplete="off">' . $icsrf() . '<input type="hidden" name="act" value="check">'
        . ($blocked ? '' : field('설치 확인 코드', 'code', '', 'text', ['autocomplete' => 'off', 'spellcheck' => 'false', 'autocapitalize' => 'none'], '아무나 설치하지 못하게, 서버의 <b>data/install-code.txt</b> 파일(FTP 로 열기)에 적힌 12글자를 적어 주세요. 이 화면을 열면 파일이 만들어집니다.'))
        . '<div class="actions"><button class="btn primary" type="submit"' . ($blocked ? ' disabled' : '') . '>다음: 데이터베이스' . icon('chevron-right') . '</button></div></form>', 1);
}

if ($step === 2) {
    $f = $S['db_form'] ?? ['host' => 'localhost', 'name' => '', 'user' => '', 'prefix' => 'au_'];
    install_page('데이터베이스', $err . '<h1>데이터베이스를 연결합니다</h1><p class="sub">다른 raju 프로그램(교적, 재정 …)과 <b>같은 데이터베이스</b>를 쓰세요. 카페24는 보통 접속 주소가 localhost 이고, 데이터베이스 이름과 아이디가 계정 아이디와 같습니다.</p>'
        . '<form method="post" autocomplete="off">' . $icsrf() . '<input type="hidden" name="act" value="db">'
        . field('접속 주소', 'host', $f['host']) . field('데이터베이스 이름', 'name', $f['name']) . field('아이디', 'user', $f['user'])
        . field('비밀번호', 'pass', '', 'password', ['autocomplete' => 'new-password'])
        . field('표 이름 앞글자', 'prefix', $f['prefix'], 'text', [], 'raju-auth 의 모든 표 이름 앞에 붙습니다. 기본값 <b>au_</b> 를 그대로 쓰세요. 다른 프로그램이 이 값으로 raju-auth 를 찾습니다.')
        . '<div class="actions"><button class="btn" type="submit" name="act" value="back" formnovalidate>' . icon('arrow-left') . '이전</button><button class="btn primary" type="submit">' . icon('database') . '연결 확인하고 다음</button></div></form>', 2);
}

if ($step === 3) {
    $cm = $S['cm'] ?? null;
    $a = $S['admin_form'] ?? ['kind' => 'church', 'site' => (string)($cm['church'] ?? ''), 'aname' => '', 'login' => ''];
    $importChoice = $cm ? '<div class="panel"><p><b>이 데이터베이스에서 교적 관리를 찾았습니다.</b> 교적 계정 ' . (int)$cm['users'] . '개(최고관리자 ' . (int)$cm['supers'] . '명)를 그대로 가져오면, 교인들은 지금 아이디와 비밀번호로 로그인하고 교적 최고관리자가 raju-auth 최고관리자가 됩니다.</p>'
        . '<div class="field check"><label><input type="radio" name="mode" value="import" checked> 교적 계정으로 시작 (권장)</label></div>'
        . '<div class="field check"><label><input type="radio" name="mode" value="new"> 교적 계정을 가져오지 않고 새 최고관리자 만들기</label></div>'
        . '<p class="muted small">교적 계정으로 시작하면 아래 최고관리자 칸은 비워 두세요.</p></div>' : '';
    install_page('사이트와 최고관리자', $err . '<h1>사이트와 최고관리자</h1><p class="sub">최고관리자는 모든 프로그램의 관리 권한을 갖습니다. 나중에 여러 명으로 늘릴 수 있습니다.</p>'
        . '<form method="post" autocomplete="off">' . $icsrf() . '<input type="hidden" name="act" value="install">' . $importChoice
        . select_field('사이트 종류', 'kind', SITE_KIND_LABELS, (string)($a['kind'] ?? 'church'), '개인 사이트에서만 프로그램을 "본인 전용"으로 정할 수 있습니다. 나중에 설정에서 바꿀 수 있습니다.')
        . field('사이트 이름', 'site', $a['site'], 'text', ['placeholder' => '예: 은혜교회, 라주 연구소'], '로그인 화면 맨 위에 보입니다.')
        . field('이름', 'aname', $a['aname'], 'text', ['placeholder' => '예: 김은혜'])
        . field('아이디', 'login', $a['login'], 'text', ['autocomplete' => 'username'])
        . field('비밀번호', 'pw', '', 'password', ['autocomplete' => 'new-password'], '8자 이상')
        . field('비밀번호 확인', 'pw2', '', 'password', ['autocomplete' => 'new-password'])
        . '<div class="actions"><button class="btn" type="submit" name="act" value="back" formnovalidate>' . icon('arrow-left') . '이전</button><button class="btn primary" type="submit">' . icon('check') . '설치하기</button></div></form>', 3);
}

unset($_SESSION['inst']);
install_page('완료', hero_icon('circle-check', 'ok') . '<h1>설치가 끝났습니다</h1>' . notice('ok', '데이터베이스 표를 만들고 최고관리자 계정을 등록했습니다.')
    . '<p class="sub">이제 각 raju 프로그램을 설치하면 이 로그인을 함께 씁니다. 방금 만든 아이디로 로그인하세요.</p>'
    . '<p><a class="btn primary" href="' . h($base) . '/login">' . icon('log-in') . '로그인하러 가기</a></p>', 4);
