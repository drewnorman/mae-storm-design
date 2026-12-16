import './gallery';
import { md } from '../../../../plugins/mae-storm-design/breakpoints.json';
import { initScrollMotion } from './scroll-motion';

const navigation = document.getElementById('site-navigation');
const toggle = document.querySelector('.site-navigation-toggle');
const mobile = window.matchMedia(`(width < ${md})`);

if (navigation && toggle) {
  const setOpen = (open, animate = true) => {
    navigation.classList.toggle('site-navigation--animating', animate);
    toggle.setAttribute('aria-expanded', String(open));
    navigation.inert = mobile.matches && !open;
  };
  const setLayout = () => {
    setOpen(mobile.matches && navigation.contains(document.activeElement), false);
    if (!mobile.matches && document.activeElement === toggle) navigation.querySelector('a')?.focus();
    toggle.hidden = !mobile.matches;
  };
  toggle.addEventListener('click', () => setOpen(navigation.inert));
  toggle.parentElement.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && mobile.matches && !navigation.inert) {
      toggle.focus();
      setOpen(false);
    }
  });
  mobile.addEventListener('change', setLayout);
  setLayout();
}

function bindFormFeedback() {
  if (!window.jQuery) return;
  const forms = '.mae-form form';
  window.jQuery(document).on('forminator:form:submit:failed', forms, function () {
    const response = this.querySelector('.forminator-response-message.forminator-loading');
    if (response?.textContent.trim()) {
      response.classList.remove('forminator-loading');
      response.classList.add('forminator-error', 'forminator-show');
      response.removeAttribute('aria-hidden');
      response.setAttribute('role', 'alert');
    }
  });
  window.jQuery(document).on('forminator:form:submit:success', forms, function () {
    const response = this.querySelector('.forminator-response-message.forminator-success');
    if (response?.textContent.trim()) {
      response.tabIndex = -1;
      response.setAttribute('role', 'status');
      response.focus({ preventScroll: true });
    }
  });
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', bindFormFeedback, { once: true });
} else {
  bindFormFeedback();
}

initScrollMotion(document.getElementById('content'));
