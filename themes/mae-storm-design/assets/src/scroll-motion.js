function revealHomeHero(hero, motion) {
  const heading = hero.querySelector('h1');
  if (!heading?.animate) return;

  const text = heading.textContent;
  const words = text.trim().split(/\s+/);
  const animations = [];
  const animate = (element, frames, delay, duration) => {
    if (element) animations.push(element.animate(frames, {
      delay, duration, easing: 'cubic-bezier(.16, 1, .3, 1)', fill: 'backwards',
    }));
  };

  heading.setAttribute('aria-label', text);
  heading.replaceChildren();
  const stagger = Math.min(120, 320 / Math.max(1, words.length - 1));
  words.forEach((word, index) => {
    const span = document.createElement('span');
    span.className = 'mae-hero__word';
    span.textContent = word;
    span.setAttribute('aria-hidden', 'true');
    if (index) heading.append(' ');
    heading.append(span);
    animate(span, [
      { opacity: 0, transform: 'translateY(.65em) rotate(3deg)', clipPath: 'inset(0 0 95%)' },
      { opacity: 1, transform: 'none', clipPath: 'inset(-.15em)' },
    ], index * stagger, 620);
  });
  const follow = (words.length - 1) * stagger + 270;
  const rise = [{ opacity: 0, transform: 'translateY(1rem)' }, { opacity: 1, transform: 'none' }];
  animate(hero.querySelector('.mae-hero__copy'), rise, follow, 470);
  animate(hero.querySelector('.mae-hero__links'), rise, follow + 140, 470);

  const finish = () => animations.forEach(animation => animation.cancel());
  motion.addEventListener('change', finish);
  hero.addEventListener('focusin', finish);
  Promise.allSettled(animations.map(animation => animation.finished)).then(() => {
    motion.removeEventListener('change', finish);
    hero.removeEventListener('focusin', finish);
    heading.textContent = text;
    heading.removeAttribute('aria-label');
  });
}

export function initScrollMotion(main) {
  if (!main || !('IntersectionObserver' in window)) return;

  const motion = window.matchMedia('screen and (prefers-reduced-motion: no-preference)');
  const bars = main.querySelectorAll('.mae-gradient-bar');
  if (bars.length) {
    const barObserver = new IntersectionObserver(entries => {
      for (const { target, isIntersecting } of entries) {
        target.classList.toggle('bar-in-view', isIntersecting);
        if (isIntersecting) target.classList.add('bar-revealed');
      }
    });
    for (const bar of bars) {
      bar.classList.add('bar-observed');
      barObserver.observe(bar);
    }
  }

  const homeIntro = '.mae-hero--home .mae-hero__inner';
  const content = [
    homeIntro,
    '.mae-hero__heading', '.mae-hero__links', '.wp-block-buttons',
    '.mae-card', 'figure', 'blockquote',
    'ul:not(.mae-cards)', 'ol:not(.mae-cards)', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'img',
  ].join(', ');

  const pending = new Set();
  for (const element of main.querySelectorAll(content)) {
    if (!element.closest('form, details, .mae-hero__art, .mae-carousel, .mae-cards--numbered') && !element.parentElement.closest(content)) pending.add(element);
  }

  let entrances;
  let inset;
  function observeEntrances() {
    // IntersectionObserver resolves percentage margins against width, even on the bottom edge.
    const nextInset = Math.round(Math.min(window.innerHeight * .20, 180));
    if (nextInset === inset || !pending.size) return;
    inset = nextInset;
    entrances?.disconnect();
    entrances = new IntersectionObserver((entries, observer) => {
      if (observer !== entrances) return;
      for (const { target, isIntersecting } of entries) {
        if (!isIntersecting || !pending.delete(target)) continue;
        entrances.unobserve(target);
        target.classList.remove('mae-awaiting');
        if (motion.matches && !target.closest('a:focus') && !target.matches(':focus-within')) {
          if (target.matches(homeIntro)) revealHomeHero(target, motion);
          else target.classList.add('mae-entering');
        }
      }
    }, { rootMargin: `0px 0px -${inset}px 0px` });
    for (const element of pending) entrances.observe(element);
  }
  observeEntrances();
  for (const element of pending) element.classList.add('mae-awaiting');
  window.addEventListener('resize', observeEntrances);

  const finishEntrance = (event) => {
    if (event.animationName.startsWith('design-enter-')) event.target.classList.remove('mae-entering');
  };
  main.addEventListener('animationend', finishEntrance);
  main.addEventListener('animationcancel', finishEntrance);
  main.addEventListener('focusin', ({ target }) => {
    if (target === main) return;
    const selector = '.mae-awaiting, .mae-entering';
    const elements = [...target.querySelectorAll(selector), target.closest(selector)];
    for (const element of elements) {
      if (!element) continue;
      if (pending.delete(element)) entrances.unobserve(element);
      element.classList.remove('mae-awaiting', 'mae-entering');
    }
  });

  const idleOnly = '.mae-hero--home, .mae-hero--about, .mae-hero--error, .mae-page--project, .mae-cards--services .mae-card';
  const glows = main.querySelectorAll(idleOnly + ', .mae-surface--newsletter, .mae-callout');
  if (!glows.length) return;

  const visible = new Set();
  let frame = 0;
  function updateGlows() {
    frame = 0;
    if (!motion.matches) return;
    const height = window.innerHeight;
    const distance = Math.min(32, window.innerWidth * .025);
    // Read all geometry before writing styles so several visible glows share one layout.
    const offsets = Array.from(visible, (element) => {
      const rect = element.getBoundingClientRect();
      const progress = (height - rect.bottom - rect.top) / (height + rect.height);
      return [element, Math.round(distance * Math.max(-1, Math.min(1, progress)))];
    });
    for (const [element, offset] of offsets) element.style.setProperty('--glow-shift', offset + 'px');
  }
  function scheduleGlows() {
    if (motion.matches && visible.size && !frame) frame = requestAnimationFrame(updateGlows);
  }
  const glowObserver = new IntersectionObserver((entries) => {
    for (const { target, isIntersecting } of entries) {
      target.classList.toggle('mae-glow-in-view', isIntersecting);
      if (target.matches(idleOnly)) continue;
      if (isIntersecting) visible.add(target);
      else visible.delete(target);
    }
    scheduleGlows();
  });
  main.classList.add('mae-motion-ready');
  for (const glow of glows) glowObserver.observe(glow);
  window.addEventListener('scroll', scheduleGlows, { passive: true });
  window.addEventListener('resize', scheduleGlows);
  motion.addEventListener('change', () => {
    for (const glow of glows) glow.style.removeProperty('--glow-shift');
    scheduleGlows();
  });
}
