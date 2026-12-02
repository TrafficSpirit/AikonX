/* Only a positive JSON receipt from the enquiry backend counts as success. */
(function () {
  var DAPEM_SRC = 'https://dapem.toolsforscale.com/api/measurement/client/ff4f8cf5cd9d86cdf1655d586304859b588d92a921576354.js';
  function consented() { try { return localStorage.getItem('aikx_cookie_consent') === 'granted'; } catch (e) { return false; } }
  function observe(id, testId, formId) {
    if (!consented()) return;
    function send() {
      var d = window.dapemMeasurement;
      if (!d) return;
      d.setConsent(consented());
      if (consented()) d.track('enquiry_submitted', { eventId: id, formId: formId || 'contact', path: location.pathname, testId: testId || undefined });
    }
    if (window.dapemMeasurement) { send(); return; }
    var script = document.createElement('script');
    script.src = DAPEM_SRC; script.async = true; script.onload = send;
    document.head.appendChild(script);
  }
  window.addEventListener('aikx:analytics-consent', function (event) {
    if (window.dapemMeasurement) window.dapemMeasurement.setConsent(event.detail === true);
  });
  /* Enquiry qualification context. First-party sessionStorage only: a path, no personal data, independent of analytics consent. */
  var BRANCH_LABEL = 'AI Search & SEO';
  /* Edit this list to extend the 'AI Search & SEO' branch. Matched as a prefix of the first page of the session. */
  var BRANCH_PREFIXES = [
    '/services/ai-search-optimization/', '/services/ai-search-optimisation/', '/services/generative-engine-optimisation/',
    '/services/answer-engine-optimisation/', '/services/chatgpt-seo/', '/pricing/seo-packages/', '/ai-visibility-audit/',
    '/services/seo/', '/services/local-seo/',
    '/blog/generative-engine-optimisation/', '/blog/get-cited-in-google-ai-overviews/', '/blog/ai-visibility-reports-explained/',
    '/blog/brand-ai-overviews-right-column/', '/blog/deepseek-search-api-authority-tiers/', '/blog/ai-visibility-audit/'
  ];
  try { if (!sessionStorage.getItem('aikx_landing_page')) sessionStorage.setItem('aikx_landing_page', location.pathname); } catch (e) {}
  function landingPage() { var v = ''; try { v = sessionStorage.getItem('aikx_landing_page') || ''; } catch (e) {} return v || location.pathname; }
  function referrerPage() {
    try { if (!document.referrer) return ''; var u = new URL(document.referrer); return u.origin + u.pathname; } catch (e) { return ''; }
  }
  function branchFor(path) {
    var p = String(path || '').toLowerCase();
    for (var i = 0; i < BRANCH_PREFIXES.length; i++) if (p.indexOf(BRANCH_PREFIXES[i]) === 0) return BRANCH_LABEL;
    return '';
  }
  /* Shared with /audit-popup.js so the homepage popup reuses the same consent, landing-page and tracking helpers. */
  window.aikxContactForm = { consented: consented, observe: observe, landingPage: landingPage, referrerPage: referrerPage, branchFor: branchFor };
  function emailBad(el) { return !/^[^@\s]+@[^@\s]+\.[^@\s]{2,}$/.test(String(el.value || '').trim()); }
  /* Every .contact-form on the page is initialised (contact page, homepage, service-page inline forms). */
  function initForm(form) {
  var note = form.querySelector('.contact-form__note');
  var btn = form.querySelector('button[type="submit"]');
  var label = btn ? btn.querySelector('.btn__label') : null;
  var idle = label ? label.textContent : '';
  var submissionId = null;
  var inFlight = false;
  /* GA4 lead parameters: identifiers only, never name, email, domain or message. */
  function leadParams() {
    var d = form.dataset || {};
    var p = { form_id: d.formId || 'contact_page', form_name: d.formName || 'contact', form_location: d.formLocation || 'contact_page', form_page: location.pathname };
    if (d.service) { p.service = d.service; p.page_path = location.pathname; }
    var b = form.querySelector('[name="budget_band"]');
    p.budget_band = (b && b.value) || '';
    p.landing_page = landingPage();
    p.branch = branchFor(p.landing_page);
    return p;
  }
  function clearErrors() {
    var errs = form.querySelectorAll ? form.querySelectorAll('.field__error') : [];
    for (var i = 0; i < errs.length; i++) errs[i].hidden = true;
    var sels = form.querySelectorAll ? form.querySelectorAll('[aria-invalid]') : [];
    for (var j = 0; j < sels.length; j++) sels[j].removeAttribute('aria-invalid');
  }
  /* Accessible error: visible message linked by aria-describedby, aria-invalid, and focus moved to the field. */
  function fieldError(el) {
    var id = el.getAttribute('aria-describedby');
    var err = id ? form.querySelector('#' + id) : null;
    clearErrors();
    if (err) err.hidden = false;
    el.setAttribute('aria-invalid', 'true');
    el.focus();
  }
  function say(message, ok) { if (note) { note.textContent = message; note.style.color = ok ? '' : '#e5483a'; note.hidden = false; } }
  form.addEventListener('change', function (event) { var t = event && event.target; if (t && t.tagName === 'SELECT' && t.value) clearErrors(); });
  form.addEventListener('input', function (event) { var t = event && event.target; if (t && t.tagName === 'INPUT' && t.getAttribute && t.getAttribute('aria-invalid') === 'true') clearErrors(); });
  form.addEventListener('submit', function (event) {
    event.preventDefault();
    if (inFlight) return;
    var trap = form.querySelector('[name="bot-field"]');
    if (trap && trap.value) return;
    var emailEl = form.querySelector('[name="email"]');
    var emailInvalid = !!(emailEl && emailEl.getAttribute('aria-describedby') && emailBad(emailEl));
    var valid = form.checkValidity();
    if (!valid || emailInvalid) {
      /* Fields with a linked inline error (Work email, budget, term) get the accessible error; others use the native prompt. */
      var bad = valid ? emailEl : form.querySelector(':invalid');
      if (bad && bad.getAttribute && bad.getAttribute('aria-describedby')) fieldError(bad); else form.reportValidity();
      return;
    }
    clearErrors();
    inFlight = true;
    submissionId = submissionId || crypto.randomUUID();
    var data = new URLSearchParams(new FormData(form));
    var testId = new URLSearchParams(location.hash.slice(1)).get('dapem-test');
    data.set('landing_page', landingPage());
    data.set('referrer_page', referrerPage());
    data.set('branch', branchFor(landingPage()));
    data.set('dapem_event_id', submissionId);
    data.set('dapem_path', location.pathname);
    data.set('dapem_analytics_consent', consented() ? 'granted' : 'denied');
    if (testId && /^[a-f0-9-]{36}$/i.test(testId)) data.set('dapem_test_id', testId);
    if (btn) btn.disabled = true;
    if (label) label.textContent = 'Sending...';
    if (note) note.hidden = true;
    fetch('/contact-submit.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'Accept': 'application/json' }, body: data.toString() })
      .then(function (response) {
        if (!response.ok) throw new Error('HTTP ' + response.status);
        return response.json();
      }).then(function (result) {
        if (result.accepted !== true || !result.eventId) throw new Error('The server did not confirm this enquiry.');
        if (consented() && typeof window.gtag === 'function') window.gtag('event', 'generate_lead', leadParams());
        observe(result.eventId, testId);
        say('Thanks! We will be in touch within two business days.', true);
        form.reset(); submissionId = null;
      }).catch(function () {
        say('Sorry, that did not send. Please email hello@aikonx.com.au or call +61 3 7058 1446.', false);
      }).then(function () { inFlight = false; if (btn) btn.disabled = false; if (label) label.textContent = idle; });
  });
  }
  // Visiting /thank-you/ does not prove a submission was accepted.
  var forms = document.querySelectorAll('.contact-form');
  for (var i = 0; i < forms.length; i++) initForm(forms[i]);
})();
