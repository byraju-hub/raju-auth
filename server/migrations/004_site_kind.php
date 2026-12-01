<?php
declare(strict_types=1);

// 사이트 종류(교회 church · 개인 personal). 값이 없으면 교회다.
// 0.5.0 에서 이미 "본인 전용" 프로그램을 만든 사이트는 개인 사이트로 둔다.

return [
    "INSERT IGNORE INTO `{p}settings` (k, v)
        SELECT 'site_kind', '\"personal\"' FROM DUAL WHERE EXISTS (SELECT 1 FROM `{p}apps` WHERE signup_mode = 'private')",
];
