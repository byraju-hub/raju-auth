<?php
declare(strict_types=1);

// 한 교인(person_id)을 두 계정에 연결하지 못하게 DB 에서도 막는다. 연결 규칙 버전은 그대로 6.
// 이미 겹쳐 있으면 가장 먼저 만든 계정의 연결만 남기고 나머지는 연결을 풀고 기록에 남긴다. (코드가 막아 왔으므로 보통 없다.)
// 여러 번 실행해도 같은 결과가 되도록 이미 있는 것은 건너뛴다.

return [
    function (PDO $pdo, string $p): void {
        $pdo->exec("UPDATE `{$p}accounts` SET person_id = NULL WHERE person_id = ''");
        foreach ($pdo->query("SELECT person_id FROM `{$p}accounts` WHERE person_id IS NOT NULL GROUP BY person_id HAVING COUNT(*) > 1")->fetchAll(PDO::FETCH_COLUMN) as $pid) {
            $st = $pdo->prepare("SELECT id FROM `{$p}accounts` WHERE person_id = ? ORDER BY id");
            $st->execute([$pid]);
            $ids = $st->fetchAll(PDO::FETCH_COLUMN);
            array_shift($ids);
            foreach ($ids as $id) {
                $pdo->prepare("UPDATE `{$p}accounts` SET person_id = NULL WHERE id = ?")->execute([$id]);
                $pdo->prepare("INSERT INTO `{$p}audit_log` (actor_name, target_id, action, detail) VALUES ('업데이트', ?, 'person_link', '중복 연결 해제')")->execute([$id]);
            }
        }
    },
    function (PDO $pdo, string $p): void {
        if (!au_index_exists($pdo, $p . 'accounts', 'uniq_person')) $pdo->exec("ALTER TABLE `{$p}accounts` ADD UNIQUE KEY uniq_person (person_id)");
        if (au_index_exists($pdo, $p . 'accounts', 'idx_person')) $pdo->exec("ALTER TABLE `{$p}accounts` DROP INDEX idx_person");
    },
];
