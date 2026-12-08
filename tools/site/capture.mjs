// 매뉴얼·소개 페이지의 화면 캡처를 처음부터 다시 만든다. 내 컴퓨터에서만 실행한다.
// 준비: MariaDB 실행, tests/env/db.cnf, 크롬, `npm install` (tools/site 에서)
// 실행: node capture.mjs     결과: docs/img/auth/*.webp
//       node capture.mjs set-cm …   적은 그림만 바꾼다
import { chromium } from 'playwright-core';
import { execFileSync, spawn } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(HERE, '../..');
const OUT = path.join(HERE, 'raw');
const PORT = 8098, B = 'http://127.0.0.1:' + PORT;
const ADMIN_PASS = 'a-' + randomBytes(9).toString('hex');
const USER_PASS = 'u-' + randomBytes(9).toString('hex');
const cnf = Object.fromEntries(fs.readFileSync(path.join(ROOT, 'tests/env/db.cnf'), 'utf8').split(/\r?\n/)
  .filter((l) => l.includes('=')).map((l) => { const i = l.indexOf('='); return [l.slice(0, i).trim(), l.slice(i + 1).trim()]; }));
const db = (...a) => execFileSync('php', [path.join(HERE, 'db.php'), ...a], { encoding: 'utf8', env: { ...process.env, DEMO_PASS: USER_PASS } }).trim();
const sql = (q) => db('sql', q);

// 임시 폴더에 새 시험 사이트
const demo = fs.mkdtempSync(path.join(os.tmpdir(), 'raju-auth-shots-'));
const auth = path.join(demo, 'www/auth');
fs.cpSync(path.join(ROOT, 'server'), auth, { recursive: true, filter: (s) => !/server[\\/]data[\\/](?!\.htaccess)/.test(s) });
fs.copyFileSync(path.join(HERE, 'router.php'), path.join(demo, 'router.php'));
fs.mkdirSync(OUT, { recursive: true });
db('reset');
const server = spawn('php', ['-S', '127.0.0.1:' + PORT, '-t', path.join(demo, 'www'), path.join(demo, 'router.php')], { stdio: 'ignore' });
await new Promise((r) => setTimeout(r, 1200));
const browser = await chromium.launch({ channel: 'chrome' });

try {
  const mk = (w = 1120, h = 760, dsf = 2) => browser.newContext({ viewport: { width: w, height: h }, deviceScaleFactor: dsf, locale: 'ko-KR' });
  const settle = (p) => p.waitForTimeout(350);
  const full = async (p, n) => { await settle(p); await p.screenshot({ path: path.join(OUT, n + '.png'), fullPage: true }); };
  const el = async (loc, n) => { await loc.scrollIntoViewIfNeeded(); await loc.screenshot({ path: path.join(OUT, n + '.png') }); };
  const go = async (p) => Promise.all([p.waitForNavigation(), p.click('button.primary')]);
  const login = async (p, id, pw) => { await p.goto(B + '/auth/login'); await p.fill('#f_login_id', id); await p.fill('#f_password', pw); await go(p); };
  const sec = (p, h2) => p.locator('section.card', { has: p.locator('h2', { hasText: h2 }) }).first();

  // 설치 화면
  { const c = await mk(880, 760); const p = await c.newPage();
    await p.goto(B + '/auth/install/'); await full(p, 'install-1');
    await p.fill('#f_code', fs.readFileSync(path.join(auth, 'data/install-code.txt'), 'utf8').trim()); await go(p);
    // 캡처에는 지어낸 값을 보이고, 그 뒤에 실제 시험 DB 값을 넣는다
    await p.fill('#f_host', 'localhost'); await p.fill('#f_name', 'sample_church'); await p.fill('#f_user', 'sample_church'); await p.fill('#f_pass', 'x'.repeat(12));
    await full(p, 'install-2');
    await p.fill('#f_host', cnf.host + ':' + cnf.port); await p.fill('#f_name', 'audemo'); await p.fill('#f_user', cnf.user); await p.fill('#f_pass', cnf.password); await go(p);
    await p.selectOption('#f_kind', 'church'); await p.fill('#f_site', '샘플교회'); await p.fill('#f_aname', '김은혜'); await p.fill('#f_login', 'admin');
    await p.fill('#f_pw', ADMIN_PASS); await p.fill('#f_pw2', ADMIN_PASS); await full(p, 'install-3'); await go(p);
    await full(p, 'install-4'); await c.close(); }
  db('seed');

  // 손님
  { const c = await mk(880, 700); const p = await c.newPage();
    await p.goto(B + '/auth/login'); await full(p, 'login'); await p.goto(B + '/auth/signup'); await full(p, 'signup'); await c.close(); }
  { const c = await mk(390, 780, 3); const p = await c.newPage(); await p.goto(B + '/auth/login'); await settle(p); await p.screenshot({ path: path.join(OUT, 'login-mobile.png') }); await c.close(); }

  // 일반 사용자
  { const c = await mk(1000, 700); const p = await c.newPage();
    await login(p, 'han', USER_PASS); await p.goto(B + '/auth/'); await full(p, 'home-user'); await p.goto(B + '/auth/me'); await full(p, 'me'); await c.close(); }
  { const c = await mk(1000, 700); const p = await c.newPage(); await login(p, 'lee', USER_PASS); await p.goto(B + '/auth/'); await full(p, 'home-new'); await c.close(); }

  // 최고관리자
  { const c = await mk(1180, 760); const p = await c.newPage();
    await login(p, 'admin', ADMIN_PASS);
    await p.goto(B + '/auth/'); await full(p, 'home-admin');
    await p.goto(B + '/auth/admin/accounts'); await full(p, 'admin-accounts');
    const choi = sql("SELECT id FROM au_accounts WHERE login_id='choi'"), han = sql("SELECT id FROM au_accounts WHERE login_id='han'");
    await p.goto(B + '/auth/admin/account?id=' + choi + '&pq=' + encodeURIComponent('최요한')); await full(p, 'admin-account-member');
    await p.goto(B + '/auth/admin/account?id=' + han); await el(sec(p, '프로그램 사용 허가'), 'admin-account-grants');
    await p.goto(B + '/auth/admin/apps'); await full(p, 'admin-apps');
    await p.goto(B + '/auth/admin/settings'); await p.waitForTimeout(1200);
    for (const [h2, n] of [['사이트와 가입', 'set-site'], ['글꼴', 'set-font'], ['로그인과 보안 수준', 'set-security'], ['방문 기록', 'set-stats'], ['교적 연결', 'set-cm'], ['메일', 'set-mail'], ['체험 계정', 'set-demo']]) await el(sec(p, h2), n);
    await p.goto(B + '/auth/admin/log'); await full(p, 'admin-log');
    sql('ALTER TABLE au_accounts DROP INDEX uniq_person'); sql("UPDATE au_meta SET v='4' WHERE k='schema_version'");
    await p.goto(B + '/auth/update'); await full(p, 'update'); await go(p); await full(p, 'update-done');
    sql('UPDATE au_sessions SET reauth_at = NOW() - INTERVAL 9 HOUR, l2_active_at = NOW() - INTERVAL 1 HOUR');
    await p.goto(B + '/auth/admin'); await full(p, 'reauth');
    await c.close(); }

  execFileSync('python', [path.join(HERE, 'webp.py'), ...process.argv.slice(2)], { stdio: 'inherit' });

  console.log('done');
} finally {
  await browser.close();
  server.kill();
  fs.rmSync(demo, { recursive: true, force: true });
}
