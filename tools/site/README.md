# 화면 캡처 도구

`docs/` 의 소개·매뉴얼 페이지(GitHub Pages)에 들어가는 **raju-auth 화면 그림**을 다시 찍습니다. 내 컴퓨터에서만 씁니다.

```
cd tools/site
npm install
node capture.mjs          # 페이지가 쓰는 그림 전부
node capture.mjs set-cm   # 적은 그림만
```

- 필요한 것: PHP, Python(Pillow), Node, 크롬, 실행 중인 MariaDB 와 `tests/env/db.cnf`.
- 로컬 DB `audemo` 를 지우고 새로 만들며, 지어낸 자료(샘플교회)만 넣습니다. 비밀번호는 실행할 때마다 새로 만듭니다.
- 페이지(`docs/*.html`)는 직접 고칩니다. raju-board 저장소의 `docs/` 와 같은 내용으로 유지합니다.
- raju-board 화면(`docs/img/board`)은 이 도구가 찍지 않습니다.
