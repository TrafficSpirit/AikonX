# Batch 1 PR notes (menu in server HTML + title/H1 updates)

## How the shared menu works
- `scripts/nav-menu.mjs` is the single source of the menu markup.
- `scripts/inject-nav.mjs` runs after `vite build` (`npm run build`) and writes the menu into every built HTML page, removes the legacy header/mobile menu (incl. the homepage 17-link list), fixes the footer Services links and checks JSON-LD (parse + BreadcrumbList names; warnings only).
- `public/nav-toggle.js` only opens/closes panels (replaces `public/site-nav.js`). `public/site-nav.css` holds the styles (focus-visible, <1024px accordion).

## Title / H1: before -> after (owner approval required before merge)
| Page | Title before | Title after | H1 before | H1 after |
|---|---|---|---|---|
| /services/ai-search-optimization/ | AI SEO Services & AI Search Optimisation \| AIkonX | AI SEO Agency Melbourne \| AI Search Optimisation \| AIkonX (57 chars) | AI search optimisation for Australian businesses | AI SEO agency Melbourne: AI search optimisation for Australian businesses |
| /services/seo/ | SEO Agency Melbourne \| SEO Services \| AIkonX | unchanged | SEO agency Melbourne: SEO services that bring in qualified enquiries | unchanged (no 'AI SEO' except the single 'AI SEO services' link) |
| /services/local-seo/ | Local SEO Services \| AIkonX | Local SEO Melbourne \| Google Map Pack Services \| AIkonX (55 chars) | Win the map pack near you | Local SEO Melbourne: win the map pack near you |

OG/Twitter titles and the Service schema name were updated to match on the AI search and Local SEO pages.
