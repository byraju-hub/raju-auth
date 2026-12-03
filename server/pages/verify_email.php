<?php
declare(strict_types=1);

// 이메일 확인 링크. 확인을 마친 이메일만 재설정에 쓰고, 사이트 안에서 겹칠 수 없다.

$tok = mail_enabled() ? find_email_token(in_get('t', 100), 'verify') : null;
$acc = $tok ? account_by_id((int)$tok['account_id']) : null;
if (!$tok || !$acc || $acc['email'] !== $tok['email']) {
    render('링크 만료', hero_icon('unlink', 'warn') . '<h1>링크를 쓸 수 없습니다</h1><p class="sub">확인 링크는 30분 동안 한 번만 쓸 수 있고, 그 사이 이메일을 바꿨다면 새 링크가 필요합니다. 내 정보에서 다시 보낼 수 있습니다.</p><p><a class="btn" href="' . h(url('/me')) . '">내 정보</a></p>');
}

if (val('SELECT id FROM ' . t('accounts') . ' WHERE verified_email = ? AND id <> ?', [$tok['email'], $acc['id']])) {
    render('이미 쓰는 이메일', hero_icon('mail', 'warn') . '<h1>확인할 수 없습니다</h1>' . notice('warn', '이 이메일은 다른 계정에서 이미 확인을 마쳤습니다. 다른 이메일을 쓰거나 담당자에게 문의해 주세요.') . '<p><a class="btn" href="' . h(url('/me')) . '">내 정보</a></p>');
}

try {
    tx(function () use ($tok, $acc) {
        q('UPDATE ' . t('email_tokens') . ' SET used_at = NOW() WHERE id = ?', [$tok['id']]);
        q('UPDATE ' . t('accounts') . ' SET verified_email = ? WHERE id = ?', [$tok['email'], $acc['id']]);
    });
} catch (PDOException $e) {
    if ($e->getCode() !== '23000') throw $e;
    render('이미 쓰는 이메일', hero_icon('mail', 'warn') . '<h1>확인할 수 없습니다</h1>' . notice('warn', '이 이메일은 다른 계정에서 이미 확인을 마쳤습니다. 다른 이메일을 쓰거나 담당자에게 문의해 주세요.') . '<p><a class="btn" href="' . h(url('/me')) . '">내 정보</a></p>');
}
audit('email_verified', (int)$acc['id'], '', null, $acc);
redirect(current_session() ? url('/me', ['m' => 'email_verified']) : url('/login', ['m' => 'email_verified']));
