/* AIkonX header behaviour. The menu markup is server-rendered into every page
   (see scripts/nav-menu.mjs); this file only opens/closes panels and never adds
   or replaces links. */
(function () {
  if (window.__sxNav) return;
  window.__sxNav = true;

  /* Load GA4 + cookie consent (single shared integration for every page). */
  if (!window.__aikxGA) {
    var ga = document.createElement('script');
    ga.src = '/analytics.js';
    document.head.appendChild(ga);
  }

  function init() {
    var wrap = document.getElementById('sx-wrap');
    if (!wrap) return;
    var items = Array.prototype.slice.call(wrap.querySelectorAll('.sx-item--mega'));
    var burger = wrap.querySelector('.sx-burger');
    var desktop = window.matchMedia('(min-width:1024px)');
    var canHover = window.matchMedia('(hover:hover)');

    function trigger(it) { return it.querySelector('.sx-link'); }
    function isOpen(it) { return it.classList.contains('is-open'); }
    function setOpen(it, on) {
      clearTimeout(it._t);
      it.classList.toggle('is-open', on);
      trigger(it).setAttribute('aria-expanded', String(on));
    }
    function closeAll() { items.forEach(function (it) { setOpen(it, false); }); }
    function openOnly(it) {
      items.forEach(function (o) { if (o !== it) setOpen(o, false); });
      setOpen(it, true);
    }
    function setMenu(on) {
      wrap.classList.toggle('is-menu-open', on);
      burger.classList.toggle('is-open', on);
      burger.setAttribute('aria-expanded', String(on));
      burger.setAttribute('aria-label', on ? 'Close menu' : 'Open menu');
      document.documentElement.classList.toggle('sx-lock', on && !desktop.matches);
      if (!on) closeAll();
    }

    items.forEach(function (it) {
      var btn = trigger(it);
      btn.addEventListener('click', function () {
        if (isOpen(it)) setOpen(it, false); else openOnly(it);
      });
      /* Hover is optional: the same panels also open by click/tap/keyboard.
         The close delay lets the pointer travel diagonally into the panel. */
      it.addEventListener('mouseenter', function () {
        if (desktop.matches && canHover.matches) openOnly(it);
      });
      it.addEventListener('mouseleave', function () {
        if (!desktop.matches || !canHover.matches) return;
        clearTimeout(it._t);
        it._t = setTimeout(function () { setOpen(it, false); }, 250);
      });
      var close = it.querySelector('.sx-close');
      if (close) close.addEventListener('click', function () { setOpen(it, false); btn.focus(); });
      it.addEventListener('focusout', function (e) {
        if (desktop.matches && isOpen(it) && e.relatedTarget && !it.contains(e.relatedTarget)) setOpen(it, false);
      });
    });

    document.addEventListener('click', function (e) {
      if (!e.target.closest || !e.target.closest('.sx-item--mega')) { if (desktop.matches) closeAll(); }
    });

    burger.addEventListener('click', function () { setMenu(!wrap.classList.contains('is-menu-open')); });
    wrap.querySelector('.sx-panel').addEventListener('click', function (e) {
      if (!desktop.matches && e.target.closest && e.target.closest('a')) setMenu(false);
    });

    document.addEventListener('keydown', function (e) {
      if (e.key !== 'Escape' && e.key !== 'Esc') return;
      var open = items.filter(isOpen)[0];
      if (open) {
        setOpen(open, false);
        trigger(open).focus();
        e.stopPropagation();
        return;
      }
      if (wrap.classList.contains('is-menu-open')) { setMenu(false); burger.focus(); }
    });

    var onChange = function () { if (desktop.matches) setMenu(false); closeAll(); };
    if (desktop.addEventListener) desktop.addEventListener('change', onChange); else desktop.addListener(onChange);

    function onScroll() { wrap.classList.toggle('is-scrolled', window.scrollY > 10); }
    window.addEventListener('scroll', onScroll, { passive: true });
    onScroll();

    /* Mark the current section (attribute only; no links are added). */
    var p = location.pathname, cur = '';
    if (p.indexOf('/about') === 0) cur = 'sx-mega-about';
    else if (p.indexOf('/services/') === 0) {
      items.forEach(function (it) {
        var links = it.querySelectorAll('.sx-mega a[href^="/services/"]');
        for (var i = 0; i < links.length; i++) {
          var h = links[i].getAttribute('href');
          if (h !== '/services/' && p.indexOf(h) === 0) cur = trigger(it).getAttribute('aria-controls');
        }
      });
    }
    items.forEach(function (it) {
      var b = trigger(it);
      if (cur && b.getAttribute('aria-controls') === cur) b.setAttribute('aria-current', 'page');
    });
  }

  if (document.getElementById('sx-wrap')) init();
  else document.addEventListener('DOMContentLoaded', init);
})();
