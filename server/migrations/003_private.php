<?php
declare(strict_types=1);

// 가입 방식에 '본인 전용'(private) 추가. 연결 규칙 버전 5.
// 본인 전용 프로그램은 사용 허가가 있는 계정만 들어간다. 최고관리자와 체험 계정도 허가 없이는 못 들어가고,
// 허가가 없는 사람에게는 첫 화면·관리 화면에 보이지 않는다.

return [
    "ALTER TABLE `{p}apps` MODIFY signup_mode ENUM('open','approval','private') NOT NULL DEFAULT 'approval'",
];
