// raju-auth 화면의 작은 동작: 위험한 버튼 확인, 로그아웃 양식 자동 제출.
document.addEventListener('submit', (e) => {
  const msg = e.target instanceof HTMLFormElement ? e.target.dataset.confirm : '';
  if (msg && !window.confirm(msg)) e.preventDefault();
});
document.querySelectorAll('form[data-autosubmit]').forEach((f) => f.requestSubmit());
