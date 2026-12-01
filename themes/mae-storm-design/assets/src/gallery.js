import { sm } from '../../../../plugins/mae-storm-design/breakpoints.json';

function carousel(gallery) {
  const slides = [...gallery.children];
  if (slides.length < 2 || !slides.every((slide) => slide.matches('.mae-media'))) return;

  const mobile = matchMedia(`(width < ${sm})`);
  const status = document.createElement('span');
  status.className = 'screen-reader-text';
  status.setAttribute('role', 'status');
  gallery.setAttribute('role', 'group');
  gallery.setAttribute('aria-label', 'Image gallery');
  gallery.setAttribute('aria-roledescription', 'carousel');
  const reduced = matchMedia('(prefers-reduced-motion: reduce)');

  let first = 0;
  let timer;
  let inView = false;
  let hovered = false;
  let transition;

  const at = (index) => slides[(index + slides.length) % slides.length];
  function layout() {
    slides.forEach((slide, index) => {
      const column = (index - first + slides.length) % slides.length;
      slide.hidden = column >= (mobile.matches ? 1 : 2);
      slide.style.gridArea = `1 / ${column + 1}`;
    });
  }

  function schedule(delay = 5000) {
    clearTimeout(timer);
    if (transition || reduced.matches || !inView || document.hidden || hovered
      || gallery.querySelector(':focus-visible') || document.querySelector('.mae-viewer[open]')) return;
    timer = setTimeout(() => move(1, true), delay);
  }

  function move(step, automatic = false) {
    if (transition) return;
    clearTimeout(timer);
    const finish = () => {
      first = (first + step + slides.length) % slides.length;
      layout();
      if (!automatic) {
        status.textContent = `Image ${first + 1} of ${slides.length}: ${at(first).querySelector('img')?.alt || ''}`;
      }
      schedule();
    };
    if (reduced.matches || !gallery.animate) {
      finish();
      return;
    }

    // When both images are visible, one must leave and re-enter simultaneously.
    const visible = mobile.matches ? [at(first)] : [at(first), at(first + 1)];
    const incoming = at(first + (step > 0 ? visible.length : -1)).cloneNode(true);
    incoming.hidden = false;
    incoming.inert = true;
    incoming.style.gridArea = `1 / ${step > 0 ? visible.length : 1}`;
    incoming.querySelector('img').loading = 'eager';
    gallery.append(incoming);

    // Travel past the page gutters, keeping the inner columns aligned at rest.
    const bounds = visible.map(slide => slide.getBoundingClientRect());
    const outside = (rect, direction) => direction > 0
      ? document.documentElement.clientWidth - rect.left : -rect.right;
    const slideBy = (slide, from, to) => slide.animate(
      [{ transform: `translateX(${from}px)` }, { transform: `translateX(${to}px)` }],
      { duration: 650, easing: 'cubic-bezier(.4, 0, .2, 1)', fill: 'both' },
    );
    const animations = visible.map((slide, i) => {
      const target = bounds[i - step];
      return slideBy(slide, 0, target ? target.left - bounds[i].left : outside(bounds[i], -step));
    });
    animations.push(slideBy(incoming, outside(incoming.getBoundingClientRect(), step), 0));
    transition = () => {
      animations.forEach(animation => animation.cancel());
      incoming.remove();
      transition = null;
      finish();
    };
    animations[0].onfinish = transition;
  }

  for (const [direction, step] of [['Previous', -1], ['Next', 1]]) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'mae-carousel__arrow';
    button.setAttribute('aria-label', direction + ' image');
    button.addEventListener('click', () => move(step));
    gallery.append(button);
  }
  gallery.append(status);
  gallery.addEventListener('keydown', (event) => {
    if (!event.target.matches('.mae-carousel__arrow')) return;
    if (event.key === 'ArrowRight' || event.key === 'ArrowLeft') {
      event.preventDefault();
      move(event.key === 'ArrowRight' ? 1 : -1);
    }
  });
  gallery.addEventListener('pointerenter', (event) => {
    if (event.pointerType === 'mouse') {
      hovered = true;
      clearTimeout(timer);
    }
  });
  gallery.addEventListener('pointerleave', () => {
    hovered = false;
    schedule(3000);
  });
  gallery.addEventListener('focusin', () => schedule());
  gallery.addEventListener('focusout', () => schedule(3000));
  document.addEventListener('visibilitychange', () => schedule());
  reduced.addEventListener('change', () => {
    transition?.();
    schedule();
  });
  mobile.addEventListener('change', layout);
  new ResizeObserver(() => transition?.()).observe(gallery);
  new IntersectionObserver(([entry]) => {
    inView = entry.isIntersecting;
    schedule();
  }).observe(gallery);
  layout();
}

function expand(link) {
  const dialog = document.createElement('dialog');
  if (!dialog.showModal) return;
  dialog.className = 'mae-viewer';
  dialog.setAttribute('aria-label', link.querySelector('img').alt || 'Full image');
  const toolbar = document.createElement('div');
  toolbar.className = 'mae-viewer__toolbar';
  const close = document.createElement('button');
  close.type = 'button';
  close.setAttribute('aria-label', 'Close full image');
  toolbar.append(close);
  close.addEventListener('click', () => dialog.close());
  dialog.addEventListener('click', (event) => {
    if (event.target === dialog) dialog.close();
  });
  dialog.addEventListener('close', () => dialog.remove());
  link.addEventListener('click', (event) => {
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    dialog.replaceChildren(toolbar, link.querySelector('picture').cloneNode(true));
    document.body.append(dialog);
    dialog.showModal();
    dialog.scrollTop = 0;
  });
}

document.querySelectorAll('.mae-carousel').forEach(carousel);
document.querySelectorAll('.mae-expand').forEach(expand);
