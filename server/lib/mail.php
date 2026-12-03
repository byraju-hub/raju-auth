<?php
declare(strict_types=1);

// 메일 보내기. 보내는 방법은 이 파일 한 곳에서 고른다(나중에 외부 SMTP·발송 서비스를 더할 자리).
// 메일이 꺼져 있으면(mail_driver = off) 이메일 확인과 재설정 화면은 보이지 않고, 비밀번호 분실은 담당자 발급만 쓴다.

const EMAIL_TOKEN_MINUTES = 30;

function mail_enabled(): bool
{
    return setting('mail_driver') !== 'off' && filter_var((string)setting('mail_from'), FILTER_VALIDATE_EMAIL) !== false;
}

/** 오늘 보낸 수 (확인·재설정 메일) */
function mail_sent_today(): int
{
    return (int)val('SELECT COUNT(*) FROM ' . t('email_tokens') . ' WHERE created_at >= CURDATE()');
}

function send_mail(string $to, string $subject, string $text): bool
{
    if (!mail_enabled() || !filter_var($to, FILTER_VALIDATE_EMAIL)) return false;
    if (mail_sent_today() >= (int)setting('mail_daily_limit')) {
        au_log('warn', 'mail: daily limit reached');
        return false;
    }
    $from = (string)setting('mail_from');
    $fromName = site_name() !== '' ? site_name() : 'raju-auth';
    $headers = implode("\r\n", [
        'From: =?UTF-8?B?' . base64_encode($fromName) . '?= <' . $from . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ]);
    $ok = match (setting('mail_driver')) {
        'mail' => @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', chunk_split(base64_encode($text)), $headers, '-f' . $from),
        default => false,
    };
    if (!$ok) au_log('warn', 'mail: send failed');
    return $ok;
}

/** 메일 속 링크의 사이트 주소 (https) */
function absolute_url(string $path): string
{
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    return (is_https() || !preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $host) ? 'https://' : 'http://') . $host . $path;
}

/** 이메일 확인이나 재설정 요청을 만들고 원문을 돌려준다. */
function new_email_token(int $accountId, string $kind, string $email): string
{
    $tok = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    q('INSERT INTO ' . t('email_tokens') . ' (token_hash, account_id, kind, email, expires_at) VALUES (?, ?, ?, ?, NOW() + INTERVAL ' . EMAIL_TOKEN_MINUTES . ' MINUTE)',
        [hash('sha256', $tok), $accountId, $kind, $email]);
    return $tok;
}

/** 쓰지 않았고 만료되지 않은 요청 */
function find_email_token(string $tok, string $kind): ?array
{
    if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $tok)) return null;
    return row('SELECT * FROM ' . t('email_tokens') . ' WHERE token_hash = ? AND kind = ? AND used_at IS NULL AND expires_at > NOW()', [hash('sha256', $tok), $kind]);
}

function send_verify_mail(array $acc): bool
{
    if (!mail_enabled() || $acc['email'] === '') return false;
    $tok = new_email_token((int)$acc['id'], 'verify', $acc['email']);
    $link = absolute_url(url('/verify-email', ['t' => $tok]));
    return send_mail($acc['email'], '[' . (site_name() ?: 'raju-auth') . '] 이메일 확인',
        "{$acc['name']}님, 아래 링크를 눌러 이메일을 확인해 주세요. 30분 동안 한 번만 쓸 수 있습니다.\n\n{$link}\n\n직접 요청하지 않았다면 이 메일을 지워 주세요.");
}
