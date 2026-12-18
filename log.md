# log.md — build progress (keeps the agent on track)

## 2026-12-13
- [x] Phase 0: Laravel 13 + Filament 5 + packages installed; Impeccable skill copied to `.claude/skills/impeccable`; gsap installed.
- [x] Phase 0: frozen schema (4 migrations, 45 tables + spatie), 40 models, enums, MoneyMath, contracts, HasModuleToggle, ModuleRegistry, TaxCalculator, DocumentNumber, Pdf layout, panel provider, DESIGN.md, docs/01_LEAD_CONTRACT.md, S1–S7 + verifier specs.
- [ ] Phase 1: S1–S7 subagents in parallel.
- [ ] Phase 2: integration, roles, phpstan, build, pass-2 polish.
- [ ] Phase 3: V1 seeder + smoke tests, browser QA, HOSTINGER_DEPLOY.md, HANDOFF.md, local commit.
- Phase 1 done: S1–S7 subagents delivered; 68 tests / 527 assertions green.
- Phase 2: policies + RoleSeeder/DatabaseSeeder, schedules (backup cleanup, mark overdue), UI studio settings wired into the panel, customer statement action, activity timelines (Invoices/Products/POs), quick-view slide-overs, `.kairos-code` mono inputs, LeadIntegrationTest. phpstan blocked (no GitHub egress).
- Phase 3: V1 KairosDemoSeeder + KairosErpSmokeTest (11 gate tests, all pass). Lead fixed PPh 22 capitalisation, `/` → `/admin`, timezone Asia/Jakarta, module card heading level. Live-server crawl of 70 admin routes clean. Browser QA not possible in VM (see VERIFIER_REPORT). Deploy docs + HANDOFF written. Final: 82 tests green.

## 2026-12-13 Hostinger deploy
- Deployed main to Hostinger via a one-off cron script (no SSH from the agent). DB u691435574_kairoserp, base seed only, no demo data.
- Added landing page, robots/sitemap/llms.txt, NoIndex middleware on the panel, kairos:create-admin, scripts/hostinger-deploy.sh, cache/compress rules in public/.htaccess.

- 2026-12-13: Live at https://invoice.kairosjakarta.com (SSL active). Agent-readiness 62 -> 73. Filament CSS served brotli (706KB -> 63KB) with 1y cache. PageSpeed API over daily quota, not run.

- 2026-12-14: Added /setup/{token} one-time admin page + kairos:admin-setup-link. Branch restarted from main after PR #3 merged.
- 2026-12-14: Phase 2 build started on claude/project-thread-g0i56q (includes PR #4). Plan in decision.md.
- 2026-12-14: Phase 2 done: pricing engine, templates + xlsx import, A4 print pack, 5 themes, ID/EN (862 strings), module store, Ctrl+K palette, API keys + MCP, private receipts, no SVG, required 2FA, Cloudflare-only TrustProxies, verified backup before migrate. 130 tests green.
- 2026-12-14: Trusted devices (90-day cookie, password re-check on sensitive pages), setup guide + reminder banner, invoice numbering ({MR}-T-{N}, continuous, editable with warnings, safe under parallel saves), logo/favicon settings with 4 starter marks, ID translations for the new screens. 146 tests green.
- 2026-12-14: Google sign-in via Cloudflare Access (signed JWT check, no password/2FA for Google sessions), Users page as the Access allow list with sync status, kairos:users, create-admin --google, Access logout. 157 tests green.

- 2026-12-18: Access removed, Google + password sign-in, Roles & Permissions, panel at `/`, cutover to erp.kairosjakarta.com. 156 tests green.
