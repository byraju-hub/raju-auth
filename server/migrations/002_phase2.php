<?php
declare(strict_types=1);

// 2단계(교적·재정·부서 전환)를 위한 변경. 연결 규칙 버전 2.
//  - person_id: 교적의 교인 번호는 UUID(36자)라서 문자로 바꾼다.
//  - imported_from: 교적 계정을 가져와 만든 계정이면 'cm'
//  - invites: 초대 링크. 링크로 가입·수락하면 교인 확인과 그 프로그램의 사용 허가가 함께 되고,
//    payload(예: 부서 관리의 부서·역할)는 invite_uses 에 남겨 프로그램이 첫 입장 때 적용한다.

$opts = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

return [
    "ALTER TABLE `{p}accounts` MODIFY person_id VARCHAR(36) NULL",
    "ALTER TABLE `{p}accounts` ADD COLUMN imported_from VARCHAR(20) NOT NULL DEFAULT '' AFTER is_demo",

    "CREATE TABLE `{p}invites` (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        token_hash CHAR(64) NOT NULL,
        app_code VARCHAR(20) NOT NULL,
        payload TEXT NULL,
        note VARCHAR(100) NOT NULL DEFAULT '',
        created_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        expires_at DATETIME NOT NULL,
        max_uses INT UNSIGNED NOT NULL DEFAULT 1,
        used_count INT UNSIGNED NOT NULL DEFAULT 0,
        revoked_at DATETIME NULL,
        UNIQUE KEY uniq_token (token_hash),
        INDEX idx_app (app_code, revoked_at, expires_at),
        CONSTRAINT fk_{p}invites_app FOREIGN KEY (app_code) REFERENCES `{p}apps`(code) ON DELETE CASCADE ON UPDATE CASCADE
    ) $opts",

    "CREATE TABLE `{p}invite_uses` (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        invite_id INT UNSIGNED NOT NULL,
        account_id INT UNSIGNED NOT NULL,
        app_code VARCHAR(20) NOT NULL,
        payload TEXT NULL,
        used_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        applied_at DATETIME NULL,
        UNIQUE KEY uniq_use (invite_id, account_id),
        INDEX idx_pending (account_id, app_code, applied_at),
        CONSTRAINT fk_{p}iu_invite FOREIGN KEY (invite_id) REFERENCES `{p}invites`(id) ON DELETE CASCADE,
        CONSTRAINT fk_{p}iu_account FOREIGN KEY (account_id) REFERENCES `{p}accounts`(id) ON DELETE CASCADE
    ) $opts",
];
