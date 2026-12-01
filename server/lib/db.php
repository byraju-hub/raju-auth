<?php
declare(strict_types=1);

// 데이터베이스 연결과 질의 도우미. 같은 DB 에 다른 raju 프로그램(cm_, fm_, dm_ …)의 표가 함께 있으므로
// raju-auth 의 모든 표 이름에는 앞글자(기본 au_)가 붙는다.

require_once __DIR__ . '/migrate.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $c = au_config();
    if (!$c) throw new RuntimeException('not installed');
    return $pdo = au_connect($c['db']);
}

/** 앞글자가 붙은 표 이름. t('accounts') → `au_accounts` */
function t(string $name): string
{
    return '`' . au_prefix() . $name . '`';
}

function au_prefix(): string
{
    return au_config()['prefix'] ?? 'au_';
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

/** @return array<int, array<string, mixed>> */
function rows(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function row(string $sql, array $params = []): ?array
{
    $r = q($sql, $params)->fetch();
    return $r === false ? null : $r;
}

function val(string $sql, array $params = []): mixed
{
    $r = q($sql, $params)->fetchColumn();
    return $r === false ? null : $r;
}

function insert_id(string $sql, array $params = []): int
{
    q($sql, $params);
    return (int)db()->lastInsertId();
}

/** IN (?, ?, ?) 자리표시자 */
function marks(array $values): string
{
    return implode(',', array_fill(0, max(1, count($values)), '?'));
}

/** 묶음 작업. 중간에 실패하면 모두 되돌린다. */
function tx(callable $fn): mixed
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $r = $fn();
        $pdo->commit();
        return $r;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
