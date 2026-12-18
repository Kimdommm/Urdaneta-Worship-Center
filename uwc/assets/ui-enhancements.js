/* Urdaneta Worship Center — site scripts.
   Everything here is an enhancement: every page, form and link still works without JavaScript. */
(() => {
  'use strict';
  const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
  const qs = (sel, root = document) => root.querySelector(sel);
  const qsa = (sel, root = document) => Array.from(root.querySelectorAll(sel));

  /* ---------- Mobile menu ---------- */
  const toggle = qs('.menu-toggle');
  const nav = qs('#primary-nav');
  if (toggle && nav) {
    const setOpen = (open) => {
      nav.classList.toggle('open', open);
      toggle.setAttribute('aria-expanded', String(open));
      toggle.setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
    };
    toggle.addEventListener('click', () => setOpen(toggle.getAttribute('aria-expanded') !== 'true'));
    qsa('a', nav).forEach((a) => a.addEventListener('click', () => setOpen(false)));
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && nav.classList.contains('open')) { setOpen(false); toggle.focus(); }
    });
    // Close the phone menu when the screen becomes desktop-sized (e.g. rotating a tablet).
    window.addEventListener('resize', () => { if (window.innerWidth > 900) setOpen(false); }, { passive: true });
  }

  /* ---------- Connect dropdown (native <details>; JS only adds closing behaviour) ---------- */
  const drops = qsa('.nav-drop');
  if (drops.length) {
    document.addEventListener('click', (e) => { drops.forEach((d) => { if (d.open && !d.contains(e.target)) d.open = false; }); });
    document.addEventListener('keydown', (e) => {
      if (e.key !== 'Escape') return;
      drops.forEach((d) => { if (d.open) { d.open = false; qs('summary', d)?.focus(); } });
    });
  }

  /* ---------- Fade-in on scroll ---------- */
  if (!reduced && 'IntersectionObserver' in window) {
    const items = qsa('main section .card, main section h2, main section .sub, .dash > div > .panel, .service-management-grid .panel');
    if (items.length) {
      const io = new IntersectionObserver((entries) => {
        entries.forEach((en) => { if (en.isIntersecting) { en.target.classList.add('revealed'); io.unobserve(en.target); } });
      }, { rootMargin: '0px 0px 60px 0px', threshold: 0.06 });
      document.documentElement.classList.add('js-motion');
      items.forEach((el) => { el.classList.add('reveal-ready'); io.observe(el); });
    }
  }

  /* ---------- Event search (Events page) ---------- */
  const finder = qs('#event-search');
  const grid = qs('#event-results');
  if (finder && grid) {
    const cards = qsa('.ev', grid);
    const status = qs('#event-search-status');
    const norm = (s) => s.toLocaleLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    finder.addEventListener('input', () => {
      const q = norm(finder.value.trim());
      let shown = 0;
      cards.forEach((c) => { const ok = !q || norm(c.textContent || '').includes(q); c.hidden = !ok; if (ok) shown++; });
      if (status) status.textContent = q ? `${shown} event${shown === 1 ? '' : 's'} found` : '';
    });
  }

  /* ---------- Back to top + scroll progress ---------- */
  const topBtn = document.createElement('button');
  topBtn.type = 'button';
  topBtn.className = 'back-to-top';
  topBtn.setAttribute('aria-label', 'Back to top');
  topBtn.title = 'Back to top';
  topBtn.textContent = '↑';
  topBtn.addEventListener('click', () => window.scrollTo({ top: 0, behavior: reduced ? 'auto' : 'smooth' }));
  const progress = document.createElement('div');
  progress.id = 'uwc-scroll-progress';
  progress.setAttribute('aria-hidden', 'true');
  document.body.append(topBtn, progress);
  let ticking = false;
  const onScroll = () => {
    const max = Math.max(0, document.documentElement.scrollHeight - window.innerHeight);
    progress.style.transform = `scaleX(${max ? Math.min(1, window.scrollY / max) : 0})`;
    topBtn.classList.toggle('is-visible', window.scrollY > 400);
    ticking = false;
  };
  const schedule = () => { if (!ticking) { ticking = true; requestAnimationFrame(onScroll); } };
  window.addEventListener('scroll', schedule, { passive: true });
  window.addEventListener('resize', schedule, { passive: true });
  schedule();

  /* ---------- Tap ripple on buttons ---------- */
  if (!reduced) {
    document.addEventListener('pointerdown', (e) => {
      if (e.button !== 0) return;
      const btn = e.target.closest?.('a.btn, button.btn, .menu-toggle');
      if (!btn || btn.disabled) return;
      const r = btn.getBoundingClientRect();
      if (r.width > 380) return;
      btn.classList.add('uwc-tap-feedback');
      const dot = document.createElement('span');
      dot.className = 'uwc-ripple';
      dot.style.left = `${e.clientX - r.left}px`;
      dot.style.top = `${e.clientY - r.top}px`;
      btn.appendChild(dot);
      dot.addEventListener('animationend', () => dot.remove(), { once: true });
    }, { passive: true });
  }

  /* ---------- Avoid double submits: disable a form's button after sending ---------- */
  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (e.defaultPrevented || !(form instanceof HTMLFormElement)) return;
    const btn = form.querySelector('button[type="submit"], button:not([type])');
    if (btn) setTimeout(() => { btn.disabled = true; btn.setAttribute('aria-busy', 'true'); }, 0);
  });
  // Pages restored with the browser's Back button get their buttons back.
  window.addEventListener('pageshow', (e) => {
    if (e.persisted) qsa('button[aria-busy="true"]').forEach((b) => { b.disabled = false; b.removeAttribute('aria-busy'); });
  });

  /* ---------- Christmas home hero: rotating service/event card + ornaments ---------- */
  const hero = qs('body.christmas-mode .hero');
  const card = hero && qs('.next', hero);
  if (!hero || !card) return;
  card.classList.add('uwc-float-card', 'uwc-service-carousel');
  const text = (el) => (el?.textContent || '').replace(/\s+/g, ' ').trim();

  const slides = [];
  const add = (s) => {
    if (!s || !s.title) return;
    const key = (s.title + '|' + s.date).toLowerCase();
    if (!slides.some((x) => (x.title + '|' + x.date).toLowerCase() === key)) slides.push(s);
  };
  // First slide: the service already shown in the card.
  const lines = qsa('p', card).map(text).filter(Boolean);
  if (lines.length > 1) add({ title: lines[0], date: lines[1], desc: lines.slice(2).join(' ') });
  else add({ title: text(qs('h3', card)) || 'UWC Services', date: lines[0] || 'See the latest schedule', desc: '' });
  // Next slides: upcoming event cards on the page (date shown as "Dec 27 · 9:00 AM").
  qsa('.xmas-event-grid .ev, .grid .ev').filter((el) => !card.contains(el)).slice(0, 8).forEach((el) => {
    const d = qs('.date', el);
    const day = d ? (d.firstChild?.textContent || '').trim() : '';
    const mon = text(qs('small', d || el));
    const time = text(qs('.meta', el)).split('·')[0].trim();
    add({ title: text(qs('h3', el)), date: [mon && day ? `${mon} ${day}` : '', time].filter(Boolean).join(' · '), desc: text(qs('.meta + p', el)) });
  });

  const list = slides.slice(0, 3);
  if (list.length > 1) {
    const track = document.createElement('div');
    track.className = 'uwc-carousel-track';
    track.setAttribute('aria-live', 'polite');
    const panels = list.map((s, i) => {
      const art = document.createElement('article');
      art.className = 'uwc-carousel-slide' + (i === 0 ? ' is-active' : '');
      const h = document.createElement('h3'); h.textContent = s.title;
      const p1 = document.createElement('p'); p1.className = 'uwc-service-date'; p1.textContent = s.date;
      art.append(h, p1);
      if (s.desc) { const p2 = document.createElement('p'); p2.className = 'uwc-service-desc'; p2.textContent = s.desc; art.append(p2); }
      track.appendChild(art);
      return art;
    });
    const navBox = document.createElement('div');
    navBox.className = 'uwc-carousel-nav';
    const mkBtn = (dir, label, sym) => { const b = document.createElement('button'); b.type = 'button'; b.className = 'uwc-carousel-btn'; b.dataset.dir = dir; b.setAttribute('aria-label', label); b.textContent = sym; return b; };
    const prev = mkBtn('prev', 'Previous', '‹');
    const next = mkBtn('next', 'Next', '›');
    const dots = document.createElement('div');
    dots.className = 'uwc-carousel-dots';
    const dotBtns = list.map((s, i) => {
      const b = document.createElement('button');
      b.type = 'button'; b.className = 'uwc-carousel-dot'; b.dataset.index = String(i);
      b.setAttribute('aria-label', `Show ${i + 1} of ${list.length}: ${s.title}`);
      dots.appendChild(b);
      return b;
    });
    navBox.append(prev, dots, next);
    card.replaceChildren(track, navBox);

    let cur = 0, timer = null;
    const show = (i) => {
      cur = (i + panels.length) % panels.length;
      panels.forEach((p, k) => { p.classList.toggle('is-active', k === cur); p.setAttribute('aria-hidden', String(k !== cur)); });
      dotBtns.forEach((b, k) => { b.classList.toggle('is-active', k === cur); b.setAttribute('aria-current', k === cur ? 'true' : 'false'); });
    };
    const stop = () => { clearInterval(timer); timer = null; };
    const start = () => { if (!reduced) { stop(); timer = setInterval(() => show(cur + 1), 5000); } };
    prev.addEventListener('click', () => { show(cur - 1); start(); });
    next.addEventListener('click', () => { show(cur + 1); start(); });
    dotBtns.forEach((b) => b.addEventListener('click', () => { show(Number(b.dataset.index)); start(); }));
    // Swipe left/right on phones.
    let x0 = null;
    card.addEventListener('pointerdown', (e) => { if (!e.target.closest('button')) x0 = e.clientX; });
    card.addEventListener('pointerup', (e) => { if (x0 !== null && Math.abs(e.clientX - x0) > 40) { show(cur + (e.clientX < x0 ? 1 : -1)); start(); } x0 = null; });
    card.addEventListener('pointercancel', () => { x0 = null; });
    card.addEventListener('mouseenter', stop);
    card.addEventListener('mouseleave', start);
    card.addEventListener('focusin', stop);
    card.addEventListener('focusout', start);
    document.addEventListener('visibilitychange', () => (document.hidden ? stop() : start()));
    show(0);
    start();
  }

  const layer = document.createElement('div');
  layer.className = 'uwc-christmas-baubles';
  layer.setAttribute('aria-hidden', 'true');
  [
    { left: '6%', size: 60, color: '#aa2634', time: '4.8s', angle: '-4deg' },
    { left: '84%', size: 74, color: '#c6a35f', time: '5.8s', angle: '5deg' },
    { left: '93%', size: 48, color: '#d9e5d9', time: '5.1s', angle: '-3deg' }
  ].forEach((b) => {
    const ball = document.createElement('div');
    ball.className = 'uwc-bauble';
    ball.style.cssText = `left:${b.left};top:0;--ball-size:${b.size}px;--ball-color:${b.color};--sway-time:${b.time};--sway-start:${b.angle}`;
    ball.innerHTML = '<span class="uwc-string"></span><span class="uwc-hook"></span><span class="uwc-orb"></span>';
    layer.appendChild(ball);
  });
  hero.appendChild(layer);
})();
