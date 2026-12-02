/* Homepage "Get your free audit" popup. The hero link points to /contact/ so it works without JavaScript;
   this script intercepts the click, builds the dialog on first use (nothing is added to the page until then)
   and posts to the same /contact-submit.php endpoint as the contact form (form-name=audit-popup).
   Load after /contact-form.js, which exposes window.aikxContactForm (consent, landing page, tracking helpers). */
(function () {
  var trigger = document.querySelector('[data-audit-popup]');
  if (!trigger) return;
  var H = window.aikxContactForm || {};
  var root = null, dialog = null, form = null, success = null, note = null, submitBtn = null, submitLabel = null;
  var lastFocus = null, inertSet = [], saved = null, submissionId = null, inFlight = false, done = false;
  var FIELDS = [
    { id: 'ap-first', err: 'ap-first-error', msg: 'Please enter your first name.', ok: function (v) { return v.length > 0 && v.length <= 100; } },
    { id: 'ap-last', err: 'ap-last-error', msg: 'Please enter your last name.', ok: function (v) { return v.length > 0 && v.length <= 100; } },
    { id: 'ap-email', err: 'ap-email-error', msg: 'Please enter a valid work email address.', ok: function (v) { return /^[^@\s]+@[^@\s]+\.[^@\s]{2,}$/.test(v) && v.length <= 254; } },
    { id: 'ap-domain', err: 'ap-domain-error', msg: 'Please enter your website or domain name, for example yourbusiness.com.au.', ok: function (v) { return /^\S+\.\S+$/.test(v) && v.length <= 300; } },
    { id: 'ap-phone', err: 'ap-phone-error', msg: 'Please enter a valid phone number (6 to 20 digits, spaces, +, -, brackets).', ok: function (v) { return /^[0-9+\-() ]{6,20}$/.test(v) && /\d{4}/.test(v.replace(/\D/g, '')); } },
    { id: 'ap-role', err: 'ap-role-error', msg: 'Please choose what best describes you.', ok: function (v) { return v.length > 0; } }
  ];
  function req() { return ' <span class="ap__req" aria-hidden="true">*</span>'; }
  function build() {
    root = document.createElement('div');
    root.className = 'ap';
    root.hidden = true;
    root.innerHTML =
      '<div class="ap__dialog" role="dialog" aria-modal="true" aria-labelledby="ap-title" tabindex="-1">' +
      '<button class="ap__close" type="button" aria-label="Close free audit form"><span aria-hidden="true">&times;</span></button>' +
      '<div class="ap__side">' +
        '<img class="ap__logo" src="/assets/images/logo-322.webp" srcset="/assets/images/logo-322.webp 322w, /assets/images/logo-508.webp 508w" sizes="128px" alt="AIkonX" width="128" height="51" decoding="async">' +
        '<h2 id="ap-title" class="ap__title">Get your free marketing audit</h2>' +
        '<figure class="ap__quote"><blockquote>Our cost per lead dropped by a third within two months. For the first time, we actually know which ads are paying for themselves.</blockquote>' +
        '<figcaption><strong>Lachlan Mitchell</strong><span>Marketing Manager, Physio Clinic</span></figcaption></figure>' +
      '</div>' +
      '<div class="ap__main">' +
      '<form class="ap__form" method="POST" action="/contact-submit.php" novalidate>' +
        '<input type="hidden" name="form-name" value="audit-popup">' +
        '<input type="hidden" name="page" value="Homepage audit popup">' +
        '<input type="hidden" name="source_url" value="https://aikonx.com.au/">' +
        '<p hidden><label>Leave this field empty: <input name="bot-field" tabindex="-1" autocomplete="off"></label></p>' +
        '<div class="ap__field"><label for="ap-first">First name' + req() + '</label><input id="ap-first" name="first_name" type="text" autocomplete="given-name" placeholder="John" required><p class="ap__error" id="ap-first-error" hidden>' + FIELDS[0].msg + '</p></div>' +
        '<div class="ap__field"><label for="ap-last">Last name' + req() + '</label><input id="ap-last" name="last_name" type="text" autocomplete="family-name" placeholder="Smith" required><p class="ap__error" id="ap-last-error" hidden>' + FIELDS[1].msg + '</p></div>' +
        '<div class="ap__field ap__field--full"><label for="ap-email">Work email' + req() + '</label><input id="ap-email" name="email" type="email" autocomplete="email" placeholder="john.smith@yourbusiness.com.au" required><p class="ap__error" id="ap-email-error" hidden>' + FIELDS[2].msg + '</p></div>' +
        '<div class="ap__field ap__field--full"><label for="ap-domain">Website / domain name' + req() + '</label><input id="ap-domain" name="domain" type="text" inputmode="url" autocomplete="url" placeholder="yourbusiness.com.au" required><p class="ap__error" id="ap-domain-error" hidden>' + FIELDS[3].msg + '</p></div>' +
        '<div class="ap__field ap__field--full"><label for="ap-phone">Phone number' + req() + '</label><input id="ap-phone" name="phone" type="tel" autocomplete="tel" placeholder="0400 000 000" required><p class="ap__error" id="ap-phone-error" hidden>' + FIELDS[4].msg + '</p></div>' +
        '<div class="ap__field ap__field--full"><label for="ap-role">What best describes you?' + req() + '</label><select id="ap-role" name="role" required><option value="">Select...</option><option value="owner_founder">Business owner/founder</option><option value="marketing">Marketing manager or team</option><option value="ecommerce">E-commerce brand</option><option value="agency">Agency or freelancer</option><option value="other">Other</option></select><p class="ap__error" id="ap-role-error" hidden>' + FIELDS[5].msg + '</p></div>' +
        '<div class="ap__field ap__field--full"><label for="ap-revenue">What is your annual revenue range?</label><select id="ap-revenue" name="revenue_range"><option value="">Select...</option><option value="under_500k">Under $500k</option><option value="500k_1m">$500k&ndash;$1M</option><option value="1m_5m">$1M&ndash;$5M</option><option value="5m_20m">$5M&ndash;$20M</option><option value="20m_plus">$20M+</option></select></div>' +
        '<button class="btn btn--cta ap__submit" type="submit"><span class="btn__label">Get my free audit</span><span class="btn__icon"><svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M4 10h10.2M10.4 5.6 15.2 10l-4.8 4.4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg></span></button>' +
        '<p class="ap__note" role="status" hidden></p>' +
      '</form>' +
      '<div class="ap__success" role="status" tabindex="-1" hidden><h3>Thanks! We&rsquo;ll be in touch within two business days.</h3><p>We&rsquo;ll review your website and send your free marketing audit.</p><button class="btn btn--cta" type="button" data-ap-close><span class="btn__label">Close</span></button></div>' +
      '</div></div>';
    document.body.appendChild(root);
    dialog = root.querySelector('.ap__dialog');
    form = root.querySelector('.ap__form');
    success = root.querySelector('.ap__success');
    note = root.querySelector('.ap__note');
    submitBtn = root.querySelector('.ap__submit');
    submitLabel = submitBtn.querySelector('.btn__label');
    /* Overlay click closes, but only when the press also started on the overlay (so text selection drags do not). */
    root.addEventListener('mousedown', function (e) { root._down = e.target === root; });
    root.addEventListener('click', function (e) {
      var t = e.target;
      if ((t === root && root._down) || (t.closest && (t.closest('[data-ap-close]') || t.closest('.ap__close')))) close();
    });
    form.addEventListener('submit', onSubmit);
    form.addEventListener('input', function (e) { var t = e.target; if (t && t.getAttribute && t.getAttribute('aria-invalid') === 'true') clearOne(t); });
    form.addEventListener('change', function (e) { var t = e.target; if (t && t.getAttribute && t.getAttribute('aria-invalid') === 'true' && t.value) clearOne(t); });
  }
  function clearOne(el) {
    el.removeAttribute('aria-invalid'); el.removeAttribute('aria-describedby');
    var err = form.querySelector('#' + el.id + '-error'); if (err) err.hidden = true;
  }
  function focusables() {
    var list = dialog.querySelectorAll('a[href],button:not([disabled]),input:not([type="hidden"]):not([disabled]),select:not([disabled]),textarea:not([disabled]),[tabindex]:not([tabindex="-1"])');
    return Array.prototype.filter.call(list, function (el) { return el.getClientRects().length > 0; });
  }
  /* Esc closes; Tab and Shift+Tab are trapped inside the dialog. */
  function onKey(e) {
    if (!root || root.hidden) return;
    if (e.key === 'Escape') { e.preventDefault(); close(); return; }
    if (e.key !== 'Tab') return;
    var f = focusables();
    if (!f.length) { e.preventDefault(); dialog.focus(); return; }
    var first = f[0], last = f[f.length - 1], active = document.activeElement;
    if (e.shiftKey && (active === first || active === dialog || !dialog.contains(active))) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && (active === last || !dialog.contains(active))) { e.preventDefault(); first.focus(); }
  }
  function lockScroll() {
    var de = document.documentElement, b = document.body;
    var gap = window.innerWidth - de.clientWidth;
    saved = { de: de.style.overflow, b: b.style.overflow, pr: b.style.paddingRight };
    de.style.overflow = 'hidden'; b.style.overflow = 'hidden';
    if (gap > 0) b.style.paddingRight = gap + 'px';
  }
  function unlockScroll() {
    if (!saved) return;
    document.documentElement.style.overflow = saved.de; document.body.style.overflow = saved.b; document.body.style.paddingRight = saved.pr;
    saved = null;
  }
  /* Background content is made inert while the dialog is open. */
  function inertOthers(on) {
    if (on) {
      Array.prototype.forEach.call(document.body.children, function (el) {
        if (el === root || el.tagName === 'SCRIPT' || el.hasAttribute('inert')) return;
        el.setAttribute('inert', ''); inertSet.push(el);
      });
    } else { inertSet.forEach(function (el) { el.removeAttribute('inert'); }); inertSet = []; }
  }
  function reset() {
    form.reset(); form.hidden = false; success.hidden = true; note.hidden = true; done = false; submissionId = null;
    Array.prototype.forEach.call(form.querySelectorAll('[aria-invalid]'), function (el) { clearOne(el); });
  }
  function open(from) {
    if (!root) build();
    if (done) reset();
    lastFocus = from || document.activeElement;
    root.hidden = false;
    lockScroll(); inertOthers(true);
    document.addEventListener('keydown', onKey, true);
    var first = form.hidden ? success : form.querySelector('input:not([type="hidden"])');
    (first || dialog).focus();
  }
  function close() {
    if (!root || root.hidden) return;
    root.hidden = true;
    document.removeEventListener('keydown', onKey, true);
    inertOthers(false); unlockScroll();
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }
  function onSubmit(event) {
    event.preventDefault();
    if (inFlight) return;
    var trap = form.querySelector('[name="bot-field"]');
    if (trap && trap.value) return;
    var firstBad = null;
    FIELDS.forEach(function (f) {
      var el = form.querySelector('#' + f.id), err = form.querySelector('#' + f.err);
      var bad = !f.ok(String(el.value || '').trim());
      err.hidden = !bad;
      if (bad) { el.setAttribute('aria-invalid', 'true'); el.setAttribute('aria-describedby', f.err); if (!firstBad) firstBad = el; }
      else { el.removeAttribute('aria-invalid'); el.removeAttribute('aria-describedby'); }
    });
    if (firstBad) { firstBad.focus(); return; }
    inFlight = true;
    submissionId = submissionId || crypto.randomUUID();
    var data = new URLSearchParams(new FormData(form));
    var testId = new URLSearchParams(location.hash.slice(1)).get('dapem-test');
    var landing = H.landingPage ? H.landingPage() : location.pathname;
    var consent = H.consented ? H.consented() : false;
    data.set('landing_page', landing);
    data.set('referrer_page', H.referrerPage ? H.referrerPage() : '');
    data.set('branch', H.branchFor ? H.branchFor(landing) : '');
    data.set('dapem_event_id', submissionId);
    data.set('dapem_path', location.pathname);
    data.set('dapem_analytics_consent', consent ? 'granted' : 'denied');
    if (testId && /^[a-f0-9-]{36}$/i.test(testId)) data.set('dapem_test_id', testId);
    submitBtn.disabled = true; submitLabel.textContent = 'Sending...'; note.hidden = true;
    fetch('/contact-submit.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json' }, body: data.toString() })
      .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
      .then(function (result) {
        if (result.accepted !== true || !result.eventId) throw new Error('The server did not confirm this request.');
        /* GA4 generate_lead once per confirmed receipt (consent-gated): identifiers only, no personal data. */
        if (consent && typeof window.gtag === 'function') window.gtag('event', 'generate_lead', { form_id: 'audit_popup', form_name: 'audit-popup', form_location: 'homepage_hero', form_page: location.pathname, landing_page: landing, branch: H.branchFor ? H.branchFor(landing) : '' });
        if (H.observe) H.observe(result.eventId, testId, 'audit-popup');
        done = true; form.hidden = true; success.hidden = false; success.focus();
      }).catch(function () {
        note.textContent = 'Sorry, that did not send. Please email hello@aikonx.com.au or call +61 3 7058 1446.';
        note.hidden = false;
      }).then(function () { inFlight = false; submitBtn.disabled = false; submitLabel.textContent = 'Get my free audit'; });
  }
  trigger.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    open(trigger);
  });
})();
