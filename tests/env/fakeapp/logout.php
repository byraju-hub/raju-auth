<?php
require __DIR__ . '/_boot.php';

// 자기 세션을 지우고 raju-auth 로그아웃으로 (모든 프로그램에서 로그아웃)
$_SESSION = [];
session_destroy();
header('Location: ' . $ra->logoutUrl(), true, 303);
