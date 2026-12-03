/* Single source for the site header/mega menu. inject-nav.mjs writes this
   markup into the static HTML of every built page, so every link is in the
   raw HTML. public/site-nav.js only opens/closes panels. */
const TEL = 'tel:+61370581446';
const PHONE = '+61 3 7058 1446';
const ARROW = '<svg viewBox="0 0 20 20" fill="none" aria-hidden="true"><path d="M4 10h10.2M10.4 5.6 15.2 10l-4.8 4.4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>';
const CARET = '<svg class="sx-caret" viewBox="0 0 10 10" aria-hidden="true" focusable="false"><path d="M2 3.5 5 6.5 8 3.5" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';
const ICONS = {
  search: '<circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4.4-4.4"/>',
  cursor: '<path d="M5 3l14 7.5-6.2 1.8L10.5 19z"/>',
  funnel: '<path d="M3 5h18l-7 8.2V19l-4-2v-3.8z"/>',
  chart: '<path d="M4 20V11M10 20V5M16 20v-6M2 20h20"/>',
  users: '<circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.4 2.7-6 6-6s6 2.6 6 6"/><path d="M16 5.2a3.2 3.2 0 010 5.6M18.2 14.4c1.9.8 3 2.6 3 5.6"/>',
  book: '<path d="M5 4h14v16H5z"/><path d="M9 8.5h6M9 12.5h6"/>',
  shield: '<path d="M12 3l8 3v6c0 4.8-3.4 7.9-8 9-4.6-1.1-8-4.2-8-9V6z"/>'
};
const ALL = ['/services/', 'View all services'];

export const MENUS = [
  { id: 'seo', label: 'AI Search &amp; SEO',
    groups: [
      { t: 'AI Search', i: 'search', l: [['AI Search Optimisation (AI SEO)', '/services/ai-search-optimization/']] },
      { t: 'SEO', i: 'chart', l: [['SEO', '/services/seo/'], ['Local SEO', '/services/local-seo/'], ['Content Marketing', '/services/content-marketing/'], ['Email Marketing &amp; Lead Nurture', '/services/email-marketing/']] }
    ],
    f: { tag: 'Free', title: 'SEO &amp; AI visibility review', text: 'See where you rank in search, where AI assistants mention you, and what to fix first.', href: '/contact/', cta: 'Get my free review' }, all: ALL },
  { id: 'paid', label: 'Paid Search',
    groups: [
      { t: 'Search Ads', i: 'search', l: [['Google &amp; Microsoft Ads', '/services/google-ads/'], ['Google Local Services Ads', '/services/local-services-ads/']] },
      { t: 'Social &amp; Display', i: 'cursor', l: [['Paid Social Advertising', '/services/paid-social/'], ['Display &amp; Remarketing', '/services/display-remarketing/']] },
      { t: 'Track the Results', i: 'chart', l: [['Call Tracking', '/services/call-tracking/']] }
    ],
    f: { tag: 'Free', title: 'Ad account audit', text: 'We review your Google, Microsoft and social ad accounts and show where budget is leaking.', href: '/contact/', cta: 'Get my free audit' }, all: ALL },
  { id: 'ux', label: 'UX &amp; AI Services',
    groups: [
      { t: 'Website Design', i: 'cursor', l: [['Website Design &amp; Development', '/services/web-design/']] },
      { t: 'UX &amp; Conversion', i: 'funnel', l: [['UX &amp; UI Design', '/services/ux-ui-design/'], ['Conversion Rate Optimisation', '/services/conversion-rate-optimization/'], ['Landing Pages &amp; Funnels', '/services/landing-pages/']] },
      { t: 'Analytics &amp; Audits', i: 'chart', l: [['Analytics &amp; Tracking Setup', '/services/analytics-tracking/'], ['Attribution &amp; Reporting', '/services/attribution-reporting/'], ['Marketing Audits', '/services/marketing-audits/']] }
    ],
    f: { tag: 'Free', title: 'Conversion review', text: 'We look at your site, tracking and funnel and show where visitors drop off.', href: '/contact/', cta: 'Get my free review' }, all: ALL },
  { id: 'about', label: 'About',
    groups: [
      { t: 'Who we are', i: 'users', l: [['About AIkonX', '/about/'], ['Our results', '/#results'], ['Contact us', '/contact/']] },
      { t: 'Resources', i: 'book', l: [['Free marketing audit', '/contact/'], ['Frequently asked questions', '/#faq'], ['All services', '/services/']] },
      { t: 'Legal', i: 'shield', l: [['Privacy policy', '/privacy/'], ['Terms of use', '/terms/']] }
    ],
    f: { tag: "Let's talk", title: 'Ready to grow?', text: 'Tell us your goals and we will come back with a plan within two business days.', href: '/contact/', cta: 'Get a Proposal' }, all: null }
];

const ico = (n) => `<span class="sx-ico" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">${ICONS[n]}</svg></span>`;
const a = (l) => `<a href="${l[1]}">${l[0]}</a>`;

function item(m) {
  const groups = m.groups.map((g) =>
    `<div class="sx-group"><div class="sx-group__h">${ico(g.i)}<span>${g.t}</span></div><ul>${g.l.map((l) => `<li>${a(l)}</li>`).join('')}</ul></div>`).join('');
  const f = m.f;
  return `<li class="sx-item sx-item--mega"><button type="button" class="sx-link" id="sx-btn-${m.id}" aria-expanded="false" aria-controls="sx-mega-${m.id}"><span>${m.label}</span>${CARET}</button>` +
    `<div class="sx-mega" id="sx-mega-${m.id}"><div class="sx-mega__in sx-cols-${m.groups.length}">${groups}` +
    `<aside class="sx-feature"><span class="sx-feature__tag">${f.tag}</span><div class="sx-feature__title">${f.title}</div><p>${f.text}</p><a class="sx-btn sx-btn--light" href="${f.href}"><span>${f.cta}</span>${ARROW}</a></aside>` +
    `<div class="sx-mega__foot">${m.all ? `<a class="sx-all" href="${m.all[0]}">${m.all[1]} &rarr;</a>` : '<span></span>'}<button type="button" class="sx-close">Close <span aria-hidden="true">&times;</span></button></div></div></div></li>`;
}

export function renderNav() {
  return `<div class="sx-wrap" id="sx-wrap" data-sx-nav>` +
    `<div class="sx-top"><div class="sx-top__in"><a class="sx-top__promo" href="/contact/"><span class="sx-top__label">Free marketing audit</span><strong>See where your ad spend is leaking</strong></a><div class="sx-top__right"><a class="sx-top__phone" href="${TEL}">${PHONE}</a></div></div></div>` +
    `<header class="sx-header"><div class="sx-header__in">` +
    `<a class="sx-logo" href="/" aria-label="AIkonX home"><img src="/assets/images/logo-slogan.svg" alt="AIkonX - Ready to Take Off" width="1764" height="532"></a>` +
    `<button class="sx-burger" type="button" aria-label="Open menu" aria-expanded="false" aria-controls="sx-panel"><span></span><span></span><span></span></button>` +
    `<div class="sx-panel" id="sx-panel"><nav class="sx-nav" aria-label="Primary"><ul class="sx-nav__list">${MENUS.map(item).join('')}</ul></nav>` +
    `<div class="sx-actions"><a class="sx-btn" href="/contact/"><span>Get a Proposal</span>${ARROW}</a><a class="sx-m-phone" href="${TEL}">${PHONE}</a></div></div>` +
    `</div></header></div>`;
}
