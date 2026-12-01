<?php
declare(strict_types=1);

// raju-auth 첫 구조. 표 이름과 열 이름은 각 프로그램의 연결 파일(raju-auth-client.php)이 그대로 읽으므로,
// 바꿀 때는 연결 규칙 버전(RajuAuthClient::CONTRACT)을 올리고 docs/CONNECTING.md 를 고친다.

$opts = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

return [
    "CREATE TABLE `{p}meta` (
        k VARCHAR(50) NOT NULL PRIMARY KEY,
        v TEXT NOT NULL
    ) $opts",

    // 사이트 설정 (가입 방식, 비밀번호 규칙, 보안 수준 시간, 메일 …). 값은 JSON.
    "CREATE TABLE `{p}settings` (
        k VARCHAR(50) NOT NULL PRIMARY KEY,
        v TEXT NOT NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) $opts",

    // 계정. 한 사람에 하나. 비밀번호는 password_hash(bcrypt)만 둔다.
    // verified_email: 확인을 마친 이메일만 들어가며 사이트 안에서 겹칠 수 없다. (확인 전이면 NULL)
    // member_status: none 교인 확인 전 · requested 확인 요청 · verified 확인됨
    "CREATE TABLE `{p}accounts` (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        login_id VARCHAR(50) NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        name VARCHAR(50) NOT NULL,
        phone VARCHAR(30) NOT NULL DEFAULT '',
        email VARCHAR(190) NOT NULL DEFAULT '',
        verified_email VARCHAR(190) NULL,
        status ENUM('active','suspended','withdrawn') NOT NULL DEFAULT 'active',
        member_status ENUM('none','requested','verified') NOT NULL DEFAULT 'none',
        member_requested_at DATETIME NULL,
        person_id INT UNSIGNED NULL,
        member_verified_by INT UNSIGNED NULL,
        member_verified_at DATETIME NULL,
        is_super TINYINT(1) NOT NULL DEFAULT 0,
        is_account_manager TINYINT(1) NOT NULL DEFAULT 0,
        must_change_password TINYINT(1) NOT NULL DEFAULT 0,
        is_demo TINYINT(1) NOT NULL DEFAULT 0,
        note VARCHAR(255) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        last_login_at DATETIME NULL,
        password_changed_at DATETIME NULL,
        UNIQUE KEY uniq_login (login_id),
        UNIQUE KEY uniq_verified_email (verified_email),
        INDEX idx_member (member_status),
        INDEX idx_person (person_id)
    ) $opts",

    // 프로그램 목록. base_path 로 시작하는 주소로만 돌려보내고, callback_path 로 입장권을 보낸다.
    // required_level: 들어갈 때 필요한 보안 수준(1 기본 · 2 최근 확인 · 3 인증 앱)
    // signup_mode: open 가입 즉시 사용 · approval 담당자 허가
    "CREATE TABLE `{p}apps` (
        code VARCHAR(20) NOT NULL PRIMARY KEY,
        name VARCHAR(50) NOT NULL,
        base_path VARCHAR(255) NOT NULL,
        callback_path VARCHAR(255) NOT NULL,
        required_level TINYINT UNSIGNED NOT NULL DEFAULT 2,
        signup_mode ENUM('open','approval') NOT NULL DEFAULT 'approval',
        enabled TINYINT(1) NOT NULL DEFAULT 1,
        sort_order INT NOT NULL DEFAULT 100,
        app_version VARCHAR(20) NOT NULL DEFAULT '',
        registered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) $opts",

    // 사용 허가 (계정 × 프로그램). status: requested 신청 · active 사용 · suspended 정지
    // is_manager: 그 프로그램의 책임자 (사용 허가와 역할을 정할 수 있음)
    "CREATE TABLE `{p}grants` (
        account_id INT UNSIGNED NOT NULL,
        app_code VARCHAR(20) NOT NULL,
        status ENUM('requested','active','suspended') NOT NULL DEFAULT 'requested',
        is_manager TINYINT(1) NOT NULL DEFAULT 0,
        requested_at DATETIME NULL,
        decided_by INT UNSIGNED NULL,
        decided_at DATETIME NULL,
        PRIMARY KEY (account_id, app_code),
        INDEX idx_app (app_code, status),
        CONSTRAINT fk_{p}grants_account FOREIGN KEY (account_id) REFERENCES `{p}accounts`(id) ON DELETE CASCADE,
        CONSTRAINT fk_{p}grants_app FOREIGN KEY (app_code) REFERENCES `{p}apps`(code) ON DELETE CASCADE ON UPDATE CASCADE
    ) $opts",

    // 로그인 세션. 쿠키에는 무작위 값만, 여기에는 그 해시만 둔다.
    // reauth_at: 마지막으로 비밀번호를 입력한 때 · l2_active_at: 보안 수준 2 이상 프로그램을 마지막으로 쓴 때
    // 로그아웃·정지·비밀번호 변경이면 revoked_at 을 채우고, 각 프로그램은 요청마다 이 줄을 확인한다.
    "CREATE TABLE `{p}sessions` (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        token_hash CHAR(64) NOT NULL,
        account_id INT UNSIGNED NOT NULL,
        remember TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        expires_at DATETIME NOT NULL,
        reauth_at DATETIME NULL,
        reauth_method VARCHAR(10) NOT NULL DEFAULT '',
        l2_active_at DATETIME NULL,
        revoked_at DATETIME NULL,
        ip VARCHAR(45) NOT NULL DEFAULT '',
        user_agent VARCHAR(255) NOT NULL DEFAULT '',
        UNIQUE KEY uniq_token (token_hash),
        INDEX idx_account (account_id, revoked_at),
        INDEX idx_expires (expires_at),
        CONSTRAINT fk_{p}sessions_account FOREIGN KEY (account_id) REFERENCES `{p}accounts`(id) ON DELETE CASCADE
    ) $opts",

    // 1회용 입장권. 32바이트 난수의 sha256 만 두고, 30초 동안 한 번만 쓴다.
    "CREATE TABLE `{p}tickets` (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        token_hash CHAR(64) NOT NULL,
        session_id BIGINT UNSIGNED NOT NULL,
        account_id INT UNSIGNED NOT NULL,
        app_code VARCHAR(20) NOT NULL,
        expires_at DATETIME NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_token (token_hash),
        INDEX idx_expires (expires_at),
        INDEX idx_account (account_id, created_at),
        CONSTRAINT fk_{p}tickets_session FOREIGN KEY (session_id) REFERENCES `{p}sessions`(id) ON DELETE CASCADE
    ) $opts",

    // 이메일 확인과 비밀번호 재설정 요청. 해시만 두고, 30분 동안 한 번만 쓴다.
    "CREATE TABLE `{p}email_tokens` (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        token_hash CHAR(64) NOT NULL,
        account_id INT UNSIGNED NOT NULL,
        kind ENUM('verify','reset') NOT NULL,
        email VARCHAR(190) NOT NULL,
        expires_at DATETIME NOT NULL,
        used_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_token (token_hash),
        INDEX idx_created (created_at),
        CONSTRAINT fk_{p}email_tokens_account FOREIGN KEY (account_id) REFERENCES `{p}accounts`(id) ON DELETE CASCADE
    ) $opts",

    // 시도 제한 (로그인 실패, 비밀번호 재확인 실패, 가입, 재설정 요청)
    "CREATE TABLE `{p}attempts` (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        kind VARCHAR(10) NOT NULL,
        login_id VARCHAR(190) NOT NULL DEFAULT '',
        ip VARCHAR(45) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_login (kind, login_id, created_at),
        INDEX idx_ip (kind, ip, created_at)
    ) $opts",

    // 접속·변경 기록. actor 는 한 사람, target 은 대상 계정.
    "CREATE TABLE `{p}audit_log` (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        actor_id INT UNSIGNED NULL,
        actor_name VARCHAR(50) NOT NULL DEFAULT '',
        target_id INT UNSIGNED NULL,
        app_code VARCHAR(20) NULL,
        action VARCHAR(40) NOT NULL,
        detail VARCHAR(255) NOT NULL DEFAULT '',
        ip VARCHAR(45) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_created (created_at),
        INDEX idx_target (target_id, created_at),
        INDEX idx_actor (actor_id, created_at)
    ) $opts",
];
