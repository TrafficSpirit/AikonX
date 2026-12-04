/* Post-build step: writes the shared nav (scripts/nav-menu.mjs) into the
   static HTML of every built page, removes the legacy header/mobile menu,
   fixes the footer Services links, and checks JSON-LD.  Usage: node scripts/inject-nav.mjs [distDir] */
import { readdirSync, readFileSync, writeFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { renderNav } from './nav-menu.mjs';

const DIST = process.argv[2] || 'dist';
const NAV = renderNav();
const CSS_LINK = '<link rel="stylesheet" href="/site-nav.css?v=2">';
const FOOTER_LINKS = {
  'Paid Search': '/services/google-ads/',
  'Paid Social': '/services/paid-social/',
  'SEO &amp; Content': '/services/seo/',
  'Analytics &amp; CRO': '/services/analytics-tracking/'
};

function walk(dir, out = []) {
  for (const n of readdirSync(dir)) {
    const p = join(dir, n);
    if (statSync(p).isDirectory()) { if (n !== 'assets') walk(p, out); }
    else if (n.endsWith('.html')) out.push(p);
  }
  return out;
}

function checkSchema(html, rel, warn) {
  const re = /<script type="application\/ld\+json">([\s\S]*?)<\/script>/g;
  let m;
  while ((m = re.exec(html))) {
    let data;
    try { data = JSON.parse(m[1]); } catch (e) { warn(`${rel}: JSON-LD does not parse (${e.message})`); continue; }
    for (const d of [].concat(data)) {
      if (d && d['@type'] === 'BreadcrumbList') {
        (d.itemListElement || []).forEach((li, i) => {
          const name = li.name || (li.item && li.item.name);
          if (!name || !String(name).trim()) warn(`${rel}: BreadcrumbList item ${i + 1} has no name`);
        });
      }
    }
  }
}

const warnings = [];
const warn = (w) => { warnings.push(w); console.warn('[nav] WARN ' + w); };
let done = 0;
const skipped = [];

for (const file of walk(DIST)) {
  const rel = relative(DIST, file);
  let html = readFileSync(file, 'utf8');
  if (html.includes('data-sx-nav')) continue;
  const hasLegacy = /<header class="nav"/.test(html);
  if (!hasLegacy && !/site-nav\.js|\/pages\.js/.test(html)) { skipped.push(rel); continue; }

  html = html.replace(/<header class="nav"[^>]*>[\s\S]*?<\/header>\s*/, '');
  html = html.replace(/<div class="mobile-menu"[^>]*>[\s\S]*?<\/div>\s*/, '');
  html = html.replace(/<body([^>]*)>/, (m) => m + NAV);
  html = html.replace('</head>', CSS_LINK + '</head>');
  // The old JS-built menu (site-nav.js) is replaced by nav-toggle.js (open/close only).
  html = html.replace(/<script src="\/site-nav\.js[^"]*"><\/script>\s*/g, '');
  html = html.replace(/<\/body>/, '<script src="/nav-toggle.js?v=1" defer></script></body>');

  // Footer "Services" column: link each item to its service page.
  html = html.replace(/<(nav|div) class="footer__col"[^>]*>\s*<h3>Services<\/h3>[\s\S]*?<\/\1>/, (col) => {
    for (const [label, href] of Object.entries(FOOTER_LINKS)) {
      col = col.replace(`<a href="/#services">${label}</a>`, `<a href="${href}">${label}</a>`);
    }
    return col;
  });
  // Footer "Company" column carries the Blog link (previously added by JS).
  html = html.replace(/<(nav|div) class="footer__col"[^>]*>\s*<h3>(?:Company|About)<\/h3>[\s\S]*?<\/\1>/, (col) =>
    col.includes('href="/blog/"') ? col : col.replace(/<\/(nav|div)>$/, '<a href="/blog/">Blog</a></$1>'));

  if (/<header class="nav"/.test(html) || /class="mobile-menu"/.test(html)) warn(`${rel}: legacy header still present`);
  checkSchema(html, rel, warn);
  writeFileSync(file, html);
  done++;
}
console.log(`[nav] injected shared nav into ${done} pages; skipped ${skipped.length}${skipped.length ? ' (' + skipped.join(', ') + ')' : ''}; ${warnings.length} warning(s)`);
