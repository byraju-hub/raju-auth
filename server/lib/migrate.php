<?php
declare(strict_types=1);

// 데이터베이스 구조 만들기와 업그레이드. 설치 화면과 "새 버전 적용"에서 함께 쓴다.
// 이 파일의 함수는 db()/au_config() 에 기대지 않고, 받은 PDO 와 앞글자만 쓴다. (설치 중에는 설정 파일이 아직 없다.)

/** 접속 정보에서 DSN 을 만든다. 접속 주소에 포트를 붙여 쓸 수 있다. 예: localhost:3307 */
function au_dsn(array $d): string
{
    $host = (string)$d['host'];
    $port = '';
    if (preg_match('/^(.+):(\d{1,5})$/', $host, $m)) {
        $host = $m[1];
        $port = ';port=' . $m[2];
    }
    return 'mysql:host=' . $host . $port . ';dbname=' . $d['name'] . ';charset=utf8mb4';
}

function au_connect(array $d): PDO
{
    $pdo = new PDO(au_dsn($d), $d['user'], $d['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET time_zone = '+09:00'");
    return $pdo;
}

/** 앞글자는 영문 소문자로 시작하고 밑줄로 끝나는 짧은 글자만 허용한다. 예: au_ */
function valid_prefix(string $p): bool
{
    return (bool)preg_match('/^[a-z][a-z0-9]{0,14}_$/', $p);
}

/** 앞글자가 붙은 표가 이미 하나라도 있으면 true */
function prefix_in_use(PDO $pdo, string $p): bool
{
    // SHOW TABLES 는 자리표시자를 받지 않으므로(서버 준비 문장) information_schema 로 찾는다.
    $st = $pdo->prepare('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE ? LIMIT 1');
    $st->execute([str_replace(['_', '%'], ['\\_', '\\%'], $p) . '%']);
    return (bool)$st->fetchColumn();
}

function current_schema_version(PDO $pdo, string $p): int
{
    try {
        $v = $pdo->query("SELECT v FROM `{$p}meta` WHERE k = 'schema_version'")->fetchColumn();
        return $v === false ? 0 : (int)json_decode((string)$v);
    } catch (PDOException) {
        return 0; // 표가 아직 없다
    }
}

/** @return string[] 번호 순서의 마이그레이션 파일 경로 */
function migration_files(string $dir): array
{
    $files = glob($dir . '/[0-9][0-9][0-9]_*.php') ?: [];
    sort($files);
    return $files;
}

/** 아직 적용하지 않은 마이그레이션을 순서대로 적용한다. @return int 적용한 파일 수 */
function run_migrations(PDO $pdo, string $p, string $dir): int
{
    // 설치 화면이 동시에 두 번 열려도 같은 변경이 겹쳐 실행되지 않게 한다
    $lock = 'raju-auth-migrate-' . $p;
    $got = (int)$pdo->query('SELECT GET_LOCK(' . $pdo->quote($lock) . ', 20)')->fetchColumn() === 1;
    if (!$got) throw new RuntimeException('다른 화면에서 새 버전을 적용하고 있습니다. 잠시 뒤 다시 열어 주세요.');
    try {
        return run_migrations_locked($pdo, $p, $dir);
    } finally {
        $pdo->query('SELECT RELEASE_LOCK(' . $pdo->quote($lock) . ')');
    }
}

function run_migrations_locked(PDO $pdo, string $p, string $dir): int
{
    $current = current_schema_version($pdo, $p);
    $applied = 0;
    foreach (migration_files($dir) as $file) {
        $n = (int)substr(basename($file), 0, 3);
        if ($n <= $current) continue;
        $statements = require $file;
        foreach ($statements as $sql) {
            if (is_callable($sql)) $sql($pdo, $p); // 문장 하나로 안 되는 변경은 함수로 적는다
            else $pdo->exec(str_replace('{p}', $p, $sql));
        }
        $st = $pdo->prepare("INSERT INTO `{$p}meta` (k, v) VALUES ('schema_version', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)");
        $st->execute([json_encode($n)]);
        $applied++;
    }
    au_write_meta($pdo, $p);
    return $applied;
}

/** 연결 규칙 버전과 프로그램 버전을 적는다. 다른 프로그램의 설치 화면이 이 값을 읽고 맞는지 확인한다. (파일에서 정해지는 값이라 누가 언제 적어도 같다) */
function au_write_meta(PDO $pdo, string $p): void
{
    $st = $pdo->prepare("INSERT INTO `{$p}meta` (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)");
    $st->execute(['contract_version', json_encode(RajuAuthClient::CONTRACT)]);
    $st->execute(['version', json_encode(AU_VERSION)]);
}

/** 저장된 구조 번호와 버전을 한 번에 읽는다. @return array{schema: int, version: string, contract: int} */
function au_state(PDO $pdo, string $p): array
{
    $m = [];
    try {
        foreach ($pdo->query("SELECT k, v FROM `{$p}meta` WHERE k IN ('schema_version','version','contract_version')")->fetchAll() as $r) $m[$r['k']] = json_decode((string)$r['v'], true);
    } catch (PDOException) {
    }
    return ['schema' => (int)($m['schema_version'] ?? 0), 'version' => (string)($m['version'] ?? ''), 'contract' => (int)($m['contract_version'] ?? 0)];
}

/** 표에 그 이름의 열이 있는가 (여러 번 실행해도 되는 마이그레이션을 쓰기 위한 도우미) */
function au_column_exists(PDO $pdo, string $table, string $column): bool
{
    $st = $pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $st->execute([$table, $column]);
    return (bool)$st->fetchColumn();
}

function au_index_exists(PDO $pdo, string $table, string $index): bool
{
    $st = $pdo->prepare('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?');
    $st->execute([$table, $index]);
    return (bool)$st->fetchColumn();
}
