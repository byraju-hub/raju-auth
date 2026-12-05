// raju-auth 소개·매뉴얼: 코드 복사, 동작 방식 그림, 목차 표시. 외부로 아무것도 보내지 않습니다.
(() => {
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;

  // 코드 복사
  document.querySelectorAll('.copy-btn').forEach((b) => {
    b.addEventListener('click', async () => {
      const code = b.parentElement.querySelector('pre')?.innerText ?? '';
      try { await navigator.clipboard.writeText(code); b.textContent = '복사함'; } catch { b.textContent = '직접 선택해 복사'; }
      setTimeout(() => (b.textContent = '복사'), 1600);
    });
  });

  // 동작 방식: 1~4 단계. 화면에 처음 들어오면 한 번 저절로 보여 주고, 누르면 그 단계로 간다.
  const flow = document.querySelector('.flow');
  if (flow) {
    const btns = [...flow.querySelectorAll('.steps button')];
    let timer = null;
    const show = (n) => {
      flow.dataset.step = String(n);
      flow.classList.remove('done');
      btns.forEach((x, i) => (i + 1 === n ? x.setAttribute('aria-current', 'step') : x.removeAttribute('aria-current')));
      if (n === 4 && !reduce) { clearTimeout(flow._d); flow._d = setTimeout(() => flow.classList.add('done'), 1500); }
    };
    const stop = () => { clearTimeout(timer); timer = null; };
    btns.forEach((b, i) => b.addEventListener('click', () => { stop(); show(i + 1); }));
    show(1);
    if (!reduce && 'IntersectionObserver' in window) {
      const io = new IntersectionObserver((es) => {
        if (!es[0].isIntersecting) return;
        io.disconnect();
        let n = 1;
        const next = () => { n += 1; if (n > 4) return; show(n); timer = setTimeout(next, 2200); };
        timer = setTimeout(next, 1400);
      }, { threshold: 0.6 });
      io.observe(flow);
    }
  }

  // 목차: 지금 읽는 곳 표시
  const links = [...document.querySelectorAll('.toc a[href^="#"]')];
  if (links.length && 'IntersectionObserver' in window) {
    const map = new Map(links.map((a) => [a.getAttribute('href').slice(1), a]));
    const io = new IntersectionObserver((es) => {
      es.forEach((e) => {
        if (!e.isIntersecting) return;
        links.forEach((a) => a.removeAttribute('aria-current'));
        map.get(e.target.id)?.setAttribute('aria-current', 'true');
      });
    }, { rootMargin: '-20% 0px -70% 0px' });
    map.forEach((_, id) => { const s = document.getElementById(id); if (s) io.observe(s); });
  }
})();
