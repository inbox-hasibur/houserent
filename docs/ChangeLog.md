# Changelog

All notable project changes for **HouseRent (`houserent.app`)** are tracked here.

## Unreleased

### Added
- `post_tolet.php` signboard upload form with cascading locations, category selector (incl. Room Sublet & Godown Sublet), mandatory signboard photo, optional exterior/interior photos, and MIME/extension/size validation.
- `core/ocr.php` OCR.space PHP cURL extraction (`get_ocr_config`, `run_ocr_space_curl`, `parse_signboard_text`, `extract_signboard_info`) supporting Bangladeshi/international phones, rent amounts (`18k`, `22,000/-`), category hints, and manual fallback.
- `core/ajax.php` `action=ocr_scan` endpoint (auth + CSRF + image validation) and live photo preview / `"Scan Phone from Signboard"` AJAX auto-fill in `assets/script.js`.
- `core/functions.php` upload & smart duplicate helpers (`validate_uploaded_image`, `save_uploaded_image`, `save_listing_or_auto_merge`) that merge photos by phone + area and auto-restore `grayed_out` listings back to `active`.
- `index.php` Idealista-inspired two-column browse page with map-free cascading filters (`Country -> Division -> City -> Area`), quick category tabs, rent/bedroom/keyword filters, grayed-out archive toggle, sorting, SVG photo fallback, and horizontal listing cards.
- `details.php` full signboard details page with location breadcrumb, archived status banner, interactive photo gallery/thumbnails, structured specs grid, open Team-Up previews, and AJAX phone reveal.
- `core/ajax.php` JSON handlers for `action=locations` and `action=reveal_phone` (`phone_views` counter + `tel:` link).
- `assets/script.js` Vanilla JS handlers for cascading location selects (`[data-location-chain]`), phone reveal (`[data-reveal-phone]`), mobile filter drawer toggle (`[data-filter-toggle]`), and gallery thumbnail switching (`[data-gallery-thumb]`).
- `core/database.sql` normalized 9-table MySQL InnoDB schema (`users`, `locations`, `listings`, `listing_images`, `team_ups`, `team_up_requests`, `status_reports`, `point_transactions`, `payout_requests`) plus realistic Bangladesh & Spain demo seed data.
- `core/db.php` singleton PDO MySQL connection with `core/local_config.php` override support and a Light Fluent setup fallback screen.
- `core/functions.php` shared helpers (`current_user`, `require_login`, `require_admin`, `csrf_token`, `verify_csrf`, `flash_set`, `flash_get`, `normalize_phone`, `category_label`, `time_ago`, `render_header`, `render_footer`).
- Working session authentication in `register.php`, `login.php`, and `logout.php` with Bcrypt password hashing and CSRF protection.
- `start` CLI script so running `php start` links XAMPP `htdocs`, starts Apache & MySQL, opens `http://localhost/houserent/`, or falls back to PHP's built-in server (`try/catch` guarded).
- `docs/ChangeLog.md` to track changes across sprints.

### Updated
- `assets/style.css` with Microsoft 365 Light Fluent browse topbar, category pills, horizontal listing cards, mobile drawer styles, `details.php` gallery/specs/Team-Up layout, and `post_tolet.php` upload/OCR styles.
- `docs/backlog.md` marking Sprint 2, Sprint 3, and Sprint 4 tasks complete.

### Removed
- `dev.bat` and `run.ps1` to keep only the single `start` file in the project root.

### Updated
- `.gitignore` and `AGENTS.md` to maintain `docs/codebase_map.md` (renamed from the longer filename) as a git-ignored, code-level debugging reference covering file tree, dependencies, and frontend/backend symbol contracts.
- `docs/backlog.md` and `docs/about_project.md` with the 4-level cascading location hierarchy (`Country -> Division -> City -> Area`), updated Sprint 1–7 checklist, and normalized table overview.
- `AGENTS.md` to require updating documentation + `docs/ChangeLog.md` and pushing to GitHub with natural 2–5 word commit messages after every development task.

## 2026-12-11 — Project Initialization (Sprint 1)

### Added
- Initial flat PHP + MySQL + HTML/CSS/Vanilla JS repository structure (`index.php`, `details.php`, `post_tolet.php`, `login.php`, `register.php`, `logout.php`, `wallet.php`, `admin/`, `core/`, `assets/`).
- `.gitignore`, `README.md`, `AGENTS.md`, `docs/about_project.md`, `docs/srs.md`, and `docs/backlog.md`.
