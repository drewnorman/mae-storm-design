import './gallery';
import { md } from '../../../../plugins/mae-storm-design/breakpoints.json';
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
