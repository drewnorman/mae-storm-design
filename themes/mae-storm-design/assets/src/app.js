import './gallery';
import { md } from '../../../../plugins/mae-storm-design/breakpoints.json';
import { initScrollMotion } from './scroll-motion';

const navigation = document.getElementById('site-navigation');
const toggle = document.querySelector('.site-navigation-toggle');
const mobile = window.matchMedia(`(width < ${md})`);

if (navigation && toggle) {
  const setOpen = (open) => {
    toggle.setAttribute('aria-expanded', String(open));
    navigation.hidden = mobile.matches && !open;
  };
  const setLayout = () => {
    if (!mobile.matches && document.activeElement === toggle) navigation.querySelector('a')?.focus();
    toggle.hidden = !mobile.matches;
    setOpen(mobile.matches && navigation.contains(document.activeElement));
  };
  toggle.addEventListener('click', () => setOpen(navigation.hidden));
  toggle.parentElement.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && mobile.matches && !navigation.hidden) {
      setOpen(false);
      toggle.focus();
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
