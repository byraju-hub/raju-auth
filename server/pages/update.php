<?php
declare(strict_types=1);

// 새 버전 마무리: 새 버전 파일을 올린 뒤 데이터베이스 구조를 바꾼다. 최고관리자가 로그인해서 직접 누른다.
// (설치 화면은 설치가 끝난 뒤에는 아무것도 바꾸지 않는다.)

$me = require_login(2);
if (!is_super($me) || is_demo($me)) {
    http_response_code(403);
    render('권한 없음', hero_icon('ban', 'warn') . '<h1>최고관리자만 열 수 있습니다</h1><p><a class="btn" href="' . h(url('/')) . '">' . icon('house') . '첫 화면으로</a></p>');
}

$files = migration_files(AU_ROOT . '/migrations');
$latest = $files ? (int)substr(basename(end($files)), 0, 3) : 0;
$now = current_schema_version(db(), au_prefix());
$msg = '';
if (is_post()) {
    if (!csrf_ok()) {
        $msg = notice('err', h(CSRF_MESSAGE));
    } elseif ($now < $latest) {
        try {
            $n = run_migrations(db(), au_prefix(), AU_ROOT . '/migrations');
            audit('settings_update', null, "새 버전 적용 (변경 {$n}건)");
            redirect(url('/update', ['m' => 'saved']));
        } catch (Throwable $e) {
            au_log('error', 'update: ' . $e->getMessage());
            $msg = notice('err', '새 버전을 적용하지 못했습니다. (' . h(preg_replace('/\s+/', ' ', mb_substr($e->getMessage(), 0, 160))) . ') 같은 화면에서 다시 시도할 수 있습니다. 계속되면 서버의 data/app.log 를 확인해 주세요.');
        }
    }
}

if ($now >= $latest) {
    render('새 버전', hero_icon('circle-check', 'ok') . '<h1>최신 상태입니다</h1>' . flash_html() . '<p class="sub">raju-auth ' . h(AU_VERSION) . ' · 연결 규칙 ' . RajuAuthClient::CONTRACT . '. 적용할 변경이 없습니다.</p><p><a class="btn primary" href="' . h(url('/')) . '">' . icon('house') . '첫 화면으로</a></p>');
}
render('새 버전 마무리', hero_icon('database', 'warn') . '<h1>새 버전을 마무리해 주세요</h1>' . $msg
    . '<p class="sub">raju-auth ' . h(AU_VERSION) . ' 파일이 올라왔습니다. 데이터베이스 구조를 새 버전으로 바꿉니다. 자료는 지워지지 않으며, 바꾸는 동안 잠깐 걸립니다. (변경 ' . ($latest - $now) . '건)</p>'
    . '<form method="post" action="' . h(url('/update')) . '">' . csrf_field() . '<div class="actions"><button class="btn primary" type="submit">' . icon('check') . '새 버전 적용</button></div></form>');
