# UI parity checks (old Next.js vs new PHP)

Screenshot the same screens on the old site and the new one, then pixel-diff them.
Playwright, pngjs and pixelmatch are loaded from a scratch folder (`PLAYWRIGHT_DIR`), so the
PHP project has no Node dependency. On Git Bash, set `MSYS_NO_PATHCONV=1` so paths like `/` are
passed through unchanged.

Old site: run a copy of `D:\trustlab` with `NEXT_PUBLIC_API_URL=http://localhost:8000/api npx next dev -p 3100`.
New site: `php manage.php runserver` (port 8000).

| Script | What it compares |
|---|---|
| `shoot.mjs <old> <new> <out> <path>...` | Static public pages, desktop 1440 + mobile 375, EN/TH (`LANGS=en,th`). |
| `booking_steps.mjs <old> <new> <out> <photo.jpg>` | Every step of the `/booking` wizard, with quote/booking API answers mocked identically. |
| `walkin_states.mjs <old> <new> <out> <page.html>` | Back-office Walk-in page in 7 states (empty form, quote, price override, customer search, loaded sale, edit modal, history). |
| `inspection_pages.mjs <old> <new> <out> <htmlDir> [pages]` | Job List (+ modal), Queue, In Progress, Completed, QR, Certificates (list, detail, send / revoke modals). `<htmlDir>` holds `<page>.html` from `php render_admin.php <page>`. |
| `lab_pages.mjs <old> <new> <out> <htmlDir> [pages]` | `/login`, Expert workbench (+ lightbox), TrustLab Cam login / day list / camera page. `<htmlDir>` holds `expert.html`, `cam-jobs.html`, `cam-job.html` from `php render_lab.php <page>`. |
| `member_pages.mjs <old> <new> <out> <htmlDir> [pages]` | `/member/login`, `/member/register` (+ errors), `/member` (+ top-up steps), `/member/profile`, `/login/line-callback`. `<htmlDir>` holds `dashboard.html` and `profile.html` from `php render_member.php <page>`. |
| `admin_more_pages.mjs <old> <new> <out> <htmlDir> [pages]` | Phase 9 back office: Dashboard, Analytics, Reports, Customers, Membership (+ slip review, top-up modal), Partners & Contacts (+ modals), Users (+ modal), Services & Pricing (+ rate editor), Promo Codes (+ form), System. `<htmlDir>` holds `<page>.html` from `php render_admin.php <page>` (dashboard, analytics, reports, customers, membership, contacts, users, pricing, promos, system). |
| `sbs.py <dir> <prefix> <out.png> [top] [height] [scale]` | Side-by-side old / new / diff image of one result. |

## Walk-in (back office)

The back office needs a staff login. For the visual check no login or data is used:

1. `php tools/ui_parity/render_walkin.php > page.html` renders the page template offline with an
   unsaved stand-in user (no account, no session).
2. `walkin_states.mjs` serves that HTML for the page URL on the new side, and answers every `/api/`
   call on both sides with the same mocked JSON. Service workers are blocked, because the old
   site's service worker would otherwise bypass the mocks.

Results so far: public pages 0.00–0.01 %, booking wizard 0–1 % (sticky header position),
Walk-in 0.00–0.02 %, phase 6–7 pages 0.00–0.03 %, member pages 0.00–0.16 % (profile on desktop 1.5 %: text antialiasing on the gradient card).
