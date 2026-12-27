# 새 프로그램 연결 안내 (연결 규칙 버전 6)

raju 프로그램(교적, 재정, 부서, 주보, 통독, raju-board …)이 raju-auth 로그인을 쓰는 방법입니다. 모든 프로그램이 이 규칙 하나를 따릅니다.

## 1. 나누는 기준

| raju-auth 가 맡는 것 | 각 프로그램이 맡는 것 |
|---|---|
| 이 사람이 누구인가 (계정, 비밀번호, 상태) | 이 프로그램에서 무엇을 할 수 있는가 (역할) |
| 이 프로그램에 들어갈 수 있는가 (사용 허가) | 어디까지 할 수 있는가 (소그룹, 부서, 회계 단위) |
| 어느 교인인가 (교적의 교인 번호) | 프로그램 안의 기록과 화면 |
| 얼마나 최근에 비밀번호를 확인했는가 (보안 수준) | 프로그램 안의 세션 |

프로그램은 자체 로그인·가입·비밀번호 화면을 두지 않습니다. 사용자 표는 남겨도 되지만 비밀번호는 두지 않고 **raju-auth 계정 번호**(`account.id`)로 연결합니다.

## 2. 넣을 파일

raju-auth 저장소의 `server/client/raju-auth-client.php` 한 개를 프로그램 폴더에 복사합니다. (raju-auth 서버도 같은 파일로 판단하므로 둘이 어긋나지 않습니다.) MIT 라이선스라 공개·비공개 프로그램 모두에 넣을 수 있습니다. Composer 나 다른 파일은 필요 없습니다.

raju-auth 와 **같은 데이터베이스**에 설치되어 있어야 합니다. 연결 파일은 raju-auth 의 표(`au_` 앞글자)를 읽기만 합니다. 쓰는 것은 입장권 삭제, 세션의 마지막 사용 시각, 이 프로그램의 초대 링크 만들기·거두기, 초대 적용 표시, 비밀번호 확인(`verifyPassword`)의 틀린 횟수와 확인 시각뿐입니다.

```php
require __DIR__ . '/lib/raju-auth-client.php';
$ra = new RajuAuthClient($pdo, [
    'app' => 'fm',          // 프로그램 이름표 (영문 소문자로 시작, 20자 이하)
    'prefix' => 'au_',      // raju-auth 표 앞글자 (설치 화면에서 입력받아 설정에 저장)
    'auth_url' => '/auth',  // raju-auth 주소
]);
```

`$pdo` 는 프로그램이 이미 쓰는 PDO 를 그대로 넘깁니다. `ERRMODE_EXCEPTION`, 시간대 `+09:00` 이어야 합니다.

## 3. 설치 화면에서 할 일

```php
$found = RajuAuthClient::detect($pdo, $auPrefix);
if (!$found['installed']) { /* "raju-auth 를 먼저 설치해 주세요" */ }
if ($found['contract'] < 2) { /* "raju-auth 를 새 버전으로 올려 주세요" */ }

RajuAuthClient::register($pdo, $auPrefix, [
    'code' => 'fm',
    'name' => '재정 관리',
    'base_path' => '/fm/',                        // 이 주소로 시작하는 곳으로만 돌려보낸다. / 로 끝나야 함
    'callback_path' => '/fm/api/v1/auth/callback', // 입장권을 받는 주소
    'required_level' => 2,                         // 처음 등록할 때만 쓰는 기본값 (뒤로는 raju-auth 관리 화면에서 정함)
    'signup_mode' => 'approval',                   // open 가입 즉시 사용 · approval 담당자 허가 · private 본인 전용(개인 사이트만) (처음 등록할 때만)
    'version' => '0.2.0',
]);
```

`register()` 는 몇 번 불러도 됩니다. 새 버전을 덮어쓸 때 다시 부르면 이름·주소·버전만 바뀌고, 관리 화면에서 정한 보안 수준·가입 방식·사용 여부는 그대로입니다.

## 4. 로그인 흐름

```
사용자 → /fm/…  (재정 세션 없음)
       → /auth/login?app=fm&return=/fm/…           ← $ra->loginUrl()
       raju-auth: 로그인 · 사용 허가 · 보안 수준 확인 (모자라면 비밀번호 재확인)
       → /fm/api/v1/auth/callback?t=입장권&r=/fm/…   ← 30초, 한 번만
재정:   $ra->redeem(t) → 재정 세션에 state 저장 → $ra->safeReturn(r) 로 이동
그 뒤:  요청마다 $ra->check(state)
```

### 입장권 받는 주소

```php
$r = $ra->redeem((string)($_GET['t'] ?? ''));
if (!$r['ok']) { /* 안내 화면, 또는 $r['url'] 로 다시 보냄 */ }
session_regenerate_id(true);                 // 세션 고정 공격 방지
$_SESSION['raju_auth'] = $r['state'];        // ['sid' => …, 'aid' => …, 'app' => 'fm']
header('Location: ' . $ra->safeReturn((string)($_GET['r'] ?? '')), true, 303);
```

### 조용한 입장 (연결 규칙 6)

누구나 보는 화면(게시판 등)은 방문자를 매번 raju-auth 로 보내지 않습니다. 그러면 raju-auth 에 로그인한 사람도 그 프로그램에서는 [로그인]을 한 번 더 눌러야 합니다.
raju-auth 는 로그인하면 사이트 전체(`/`)에 `au_who` 쿠키를 둡니다(로그인 값이 아니라 세션 번호의 서명). 이 값이 있으면 화면을 보여 주기 전에 한 번만 조용히 다녀옵니다.

```php
// 이 프로그램의 세션이 없을 때, GET 화면에서만
$who = RajuAuthClient::signedInHint();
if ($who !== '' && ($_COOKIE['xx_try'] ?? '') !== hash('sha256', $who)) {
    setcookie('xx_try', hash('sha256', $who), ['path' => '/xx/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
    header('Location: ' . $ra->silentUrl(), true, 302);   // /auth/login?app=xx&return=…&silent=1
    exit;
}
```

raju-auth 는 로그인이 살아 있고 사용 허가·보안 수준이 맞으면 입장권을 붙여 보내고, 아니면 **로그인 화면이나 안내 화면 없이** `return` 으로 그냥 돌려보냅니다. 돌아온 뒤에도 세션이 없으면 시도 표시(`xx_try`)가 같아 다시 보내지 않으므로 되풀이되지 않습니다. 다시 로그인하면 `au_who` 값이 바뀌어 한 번 더 시도합니다. 연결 규칙 5 이하의 raju-auth 는 `silent` 를 몰라 로그인 화면을 보이므로, `detect()` 로 6 이상인지 확인한 뒤에 씁니다.

### 요청마다

```php
$r = $ra->check($_SESSION['raju_auth'] ?? null);
if (!$r['ok']) {
    if (in_array($r['reason'], ['login', 'forbidden'], true)) unset($_SESSION['raju_auth']);
    // 화면 요청: header('Location: ' . $r['url']);
    // API 요청: 401 과 함께 {reason, url, message} 를 돌려주고, 화면이 url 로 이동
}
$me = $r['account'];
```

`check()` 는 DB 질의 한 번으로 다음을 모두 확인합니다. 그래서 **raju-auth 에서 로그아웃·정지·비밀번호 변경을 하면 모든 프로그램에서 다음 요청 때 끝납니다.**

- raju-auth 세션이 살아 있는가 (로그아웃·만료·강제 종료 아님)
- 계정이 사용 중인가
- 이 프로그램의 사용 허가가 있는가
- 비밀번호 강제 변경 중이 아닌가
- 필요한 보안 수준을 만족하는가

| reason | 뜻 | 할 일 |
|---|---|---|
| `login` | 로그인이 필요 (로그아웃, 정지, 비밀번호 변경, 만료) | 프로그램 세션을 지우고 `url` 로 |
| `reauth` | 보안 수준이 모자람 | 세션은 두고 `url` 로 (비밀번호만 다시 물음) |
| `password` | 임시 비밀번호로 로그인함 | `url` 로 (새 비밀번호를 정하고 돌아옴) |
| `forbidden` | 사용 허가가 없음 | 프로그램 세션을 지우고 `message` 를 보여 주거나 `url`(raju-auth 첫 화면)로 |

`$r['account']`:

| 이름 | 뜻 |
|---|---|
| `id` | raju-auth 계정 번호. 프로그램의 사용자 표는 이 값으로 연결 |
| `login_id`, `name`, `phone` | 아이디, 이름, 휴대전화 |
| `email` | 확인을 마친 이메일만 (없으면 null) |
| `person_id` | 교적의 교인 번호(UUID 문자, 연결하지 않았으면 null) |
| `member_verified` | 교인 확인을 마쳤는가 |
| `is_super` | 최고관리자. 이 프로그램의 관리 권한을 자동으로 갖는다. **민감한 자료(예: 재정의 개인별 헌금)는 프로그램 역할을 따로 받아야 보이게** 한다 |
| `is_account_manager` | 계정 담당 |
| `is_manager` | 이 프로그램의 책임자 (사용 허가·역할을 정할 수 있음). 최고관리자도 true |
| `is_demo` | 체험 계정(demo / 1234). 사용 허가 없이 모든 프로그램에 들어오고 최고관리자·책임자가 아니다. 프로그램은 **쓰기를 막고**, 민감한 자료는 가짜 자료로 바꾸거나 숨긴다 |

## 5. 보안 수준

| 수준 | 조건 |
|---|---|
| 1 기본 | 로그인 (30일 로그인 유지 허용) |
| 2 최근 확인 | 최근 8시간 안에 비밀번호 입력 **그리고** 수준 2 이상 프로그램을 30분 안에 씀 |
| 3 인증 앱 | 수준 2 + 인증 앱 번호 (7단계 전까지는 수준 2와 같음) |

시간 값은 raju-auth 사이트 설정에서 바꿀 수 있고, 연결 파일이 같은 값을 읽습니다. 수준 2의 "30분"은 교적·재정·부서처럼 수준 2 이상인 모든 프로그램이 함께 셉니다(재정에서 일하는 동안 교적으로 넘어가도 다시 묻지 않음).

프로그램 기본 수준은 raju-auth 관리 화면에서 정합니다. 프로그램 안의 특정 작업만 더 높게 요구하려면:

```php
$r = $ra->check($_SESSION['raju_auth'] ?? null, 3);   // 예: 재정 결재, 백업 내려받기
```

### 하려는 일 바로 앞에서 비밀번호를 다시 받을 때

결재 서명처럼 "지금 이 자리에 본인이 있는가"를 확인해야 하면, 프로그램 화면에서 비밀번호를 받아 연결 파일로 검사합니다. 비밀번호는 저장하거나 기록하지 않습니다. (규칙 3)

```php
$r = $ra->verifyPassword($_SESSION['raju_auth'] ?? null, $password);
// 'ok' 맞음 · 'wrong' 틀림 · 'throttled' 여러 번 틀려 15분 막음 · 'login' 로그인이 끝남
```

## 6. 로그아웃

프로그램의 로그아웃 버튼은 자기 세션을 지운 뒤 raju-auth 로그아웃으로 보냅니다. 모든 프로그램에서 로그아웃됩니다.

```php
$_SESSION = []; session_destroy();
header('Location: ' . $ra->logoutUrl(), true, 303);
```

## 7. 초대 링크

프로그램의 책임자가 사람을 초대할 때 씁니다(예: 부서 관리에서 "유초등부 교사로 초대"). 프로그램 안의 담당자(예: 부서 관리자)에게 맡길 때는 `delegated: true` 를 주고, **그 권한 확인은 프로그램이 합니다** (규칙 4). 링크로 가입하거나 수락하면 **교인 확인과 이 프로그램의 사용 허가가 함께** 되고, 만들 때 담은 내용(`payload`)이 프로그램에 전달됩니다.

```php
// 만들기 (책임자만. 담당자에게 맡기면 delegated: true. 아니면 예외)
$inv = $ra->createInvite($me['id'], ['dept' => 3, 'role' => 'teacher'], days: 7, maxUses: 1, note: '유초등부 교사');
// $inv['url'] = '/auth/invite?t=…' — 지금만 알 수 있으니 화면에 보여 주고 복사하게 한다

// 첫 입장 때 (입장권을 받은 직후나 요청마다 가볍게)
foreach ($ra->pendingInvites($me['id']) as $p) {
    // $p['payload'] 를 이 프로그램의 역할로 적용 (예: 부서 3의 교사)
    $ra->markInviteApplied($p['use_id']);
}

$ra->invites();          // 쓸 수 있는 초대 목록
$ra->revokeInvite($id);  // 거두기
```

만든 사람이 정지·탈퇴했거나 이 프로그램의 사용 허가를 잃으면 그 사람이 만든 링크는 통하지 않습니다(raju-auth 0.8.0).

raju-auth 관리 › 프로그램에서도 내용 없는 초대 링크를 만들고 거둘 수 있습니다.

## 8. 그 밖의 도우미

| 함수 | 쓰임 |
|---|---|
| `$ra->names([3, 7])` | 기록 화면의 "누가 했는지" 이름. 삭제한 계정은 `(삭제된 계정)`. `[3 => '김교인', 7 => '이집사']` |
| `$ra->account(3)` | 계정 한 개의 요약과 `can_use` (이 프로그램 사용 가능 여부) |
| `$ra->passwordUrl()` | 비밀번호 변경 화면 주소 |
| `$ra->homeUrl()` | raju-auth 첫 화면 (내 프로그램, 내 정보) |
| `RajuAuthClient::isSafePath($p)` | 같은 사이트 안의 안전한 경로인가 |

## 9. 지켜야 할 것

- 쿠키는 지금처럼 자기 폴더(`/fm`)에만 보냅니다. raju-auth 쿠키(`/auth`)를 읽지 않습니다.
- CSRF 확인과 Origin 확인은 각 프로그램이 지금처럼 합니다.
- 입장권을 받으면 반드시 `session_regenerate_id(true)` 를 부릅니다.
- 돌아갈 주소는 `safeReturn()` 을 거친 값만 씁니다.
- 연결 파일을 고치지 않습니다. 고칠 일이 생기면 raju-auth 저장소에서 고치고 연결 규칙 버전을 올립니다.

## 10. 연결 규칙 버전

`RajuAuthClient::CONTRACT` 와 raju-auth 의 `meta.contract_version` 이 같은 번호입니다. 표·열·판단 규칙이 바뀌면 번호를 올리고 이 문서에 바뀐 점을 적습니다. 각 프로그램은 설치 화면에서 `detect()` 로 필요한 최소 번호를 확인합니다.

| 버전 | 바뀐 점 |
|---|---|
| 1 | 처음 (raju-auth 0.1.0) |
| 2 | `person_id` 가 문자(교적 UUID), 체험 계정(`is_demo`)은 모든 프로그램에 들어가고 `is_super` 는 false, 초대 링크 (raju-auth 0.2.0) |
| 3 | `verifyPassword()` (raju-auth 0.3.0) |
| 4 | `createInvite(..., delegated: true)`: 프로그램이 권한을 확인한 담당자가 초대 (raju-auth 0.4.0) |
| 5 | 가입 방식 `private`(본인 전용): 사용 허가가 있는 계정만 들어가며 최고관리자·체험 계정도 예외 없음, 허가가 없으면 `reason` 은 `private_app`, 초대 링크 없음. 본인 전용 프로그램은 5 이상의 연결 파일을 씀 (raju-auth 0.5.0). 0.5.1 부터 본인 전용은 사이트 설정의 사이트 종류가 "개인"인 곳에서만 등록·선택할 수 있음 |
| 6 | 조용한 입장: `/login?…&silent=1`, `silentUrl()`, `signedInHint()` (raju-auth 0.6.0) |

`denyMessage($reason, $appName, $memberWord = '교인')` 의 세 번째 값은 사이트 종류에 따라 '교인' 또는 '구성원'으로 바뀝니다(연결 규칙 번호는 그대로). raju-auth 0.7.0 부터 설치가 끝난 뒤의 설치 화면은 데이터베이스를 바꾸지 않습니다. 새 버전의 구조 변경은 최고관리자가 `/auth/update` 에서 적용하고, 구조 변경이 없는 새 버전은 저절로 `meta.version` 이 맞춰집니다. 프로그램의 설치 화면은 `detect()` 로 `contract` 만 확인하면 됩니다.
