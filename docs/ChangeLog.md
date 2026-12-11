# Changelog

All notable project changes for **HouseRent (`houserent.app`)** are tracked here.

## Unreleased

### Added
- `assets/demo/*.svg` offline demo signboard, exterior, and interior images linked to seeded listings in `core/database.sql` (plus a pending Sylhet listing, pending vacant-again report, and pending bKash payout for Admin demo).
- Points Engine helpers (`award_points`, `award_listing_approval_points`) in `core/functions.php` crediting `+50` base + `+20` extra photos + `+15` complete details on approval, `+15` on duplicate merge/restore, and `+10` on verified status reports.
- `wallet.php` Contributor Points Wallet showing available points, uploaded signboard table, transaction history, and bKash/Nagad MFS payout requests.
- `admin/index.php` moderation dashboard to approve/reject pending uploads (crediting points), verify/dismiss status reports, inspect multi-photo merges, and mark paid or reject/refund payout requests.
- `admin/locations.php` dynamic cascading locations CRUD panel (add Country/Division/City/Area, rename inline, and safely delete unused locations).
- Direct dial phone icon buttons (`tel:`) with background `phone_views` tracking and one-tap Copy buttons on `index.php` and `details.php` (`assets/script.js`).
- Sprint 5 archive lifecycle endpoints in `core/ajax.php` (`action=mark_rented`, `action=report_vacant`) storing entries in `status_reports` and transitioning active listings to `grayed_out` with `marked_rented_at`.
- Sprint 5 Co-Tenant Team-Up endpoints in `core/ajax.php` (`action=teamup_create`, `action=teamup_join`, `action=teamup_respond`) with slot counting and organizer acceptance/decline.
- Interactive archive reporting ("Mark as Rented" and "Report Vacant Again") and full Co-Tenant Team-Up creation/join/accept UI in `details.php` and quick "Mark Rented" card action in `index.php` wired via `assets/script.js`.
- `post_tolet.php` signboard upload form with cascading locations, category selector (incl. Room Sublet & Godown Sublet), mandatory signboard photo, optional exterior/interior photos, and MIME/extension/size validation.
- `core/ocr.php` OCR.space PHP cURL extraction (`get_ocr_config`, `run_ocr_space_curl`, `parse_signboard_text`, `extract_signboard_info`) supporting Bangladeshi/international phones, rent amounts (`18k`, `22,000/-`), category hints, and manual fallback.
- `core/ajax.php` `action=ocr_scan` endpoint (auth + CSRF + image validation) and live photo preview / `"Scan Phone from Signboard"` AJAX auto-fill in `assets/script.js`.
- `core/functions.php` upload & smart duplicate helpers (`validate_uploaded_image`, `save_uploaded_image`, `save_listing_or_auto_merge`) that merge photos by phone + area and auto-restore `grayed_out` listings back to `active`.
- `index.php` Idealista-inspired two-column browse page with map-free cascading filters, quick category tabs, rent/bedroom/keyword filters, grayed-out archive toggle, sorting, SVG photo fallback, and horizontal listing cards.
- `details.php` full signboard details page with location breadcrumb, archived status banner, interactive photo gallery/thumbnails, structured specs grid, and AJAX phone reveal.
- `core/ajax.php` JSON handlers for `action=locations` and `action=reveal_phone` (`phone_views` counter + `tel:` link).
- `core/database.sql` normalized 9-table MySQL InnoDB schema (`users`, `locations`, `listings`, `listing_images`, `team_ups`, `team_up_requests`, `status_reports`, `point_transactions`, `payout_requests`) plus Bangladesh 8-division, 72-city/district, 596-area seed data.
- `core/db.php` singleton PDO MySQL connection with `core/local_config.php` override support and a Light Fluent setup fallback screen.
- `core/functions.php` shared helpers (`current_user`, `require_login`, `require_admin`, `csrf_token`, `verify_csrf`, `flash_set`, `flash_get`, `normalize_phone`, `category_label`, `time_ago`, `render_header`, `render_footer`).
- Working session authentication in `register.php`, `login.php`, and `logout.php` with Bcrypt password hashing and CSRF protection.
- `start` CLI script so running `php start` links XAMPP `htdocs`, starts Apache & MySQL, opens `http://localhost/houserent/`, or falls back to PHP's built-in server (`try/catch` guarded).
- `docs/ChangeLog.md` to track changes across sprints.

### Removed
- Non-Bangladesh demo location entries from `core/database.sql` and EUR special-casing from `index.php` and `details.php` (replaced with full Bangladesh 8-division, 64-district coverage and Chattogram commercial office demo listing).
- Long hyphens (em-dashes/en-dashes), decorative emojis, and markdown horizontal dividers across PHP files, CSS, JS, and documentation.
- `dev.bat` and `run.ps1` to keep only the single `start` file in the project root.

### Updated
- `post_tolet.php` redesigned into a lightweight modern quick-post experience with tap/drop signboard uploader, clickable category pill chips, compact 3-level location selector, optional auto-generated headline, and collapsible accordion for bonus photos/details.
- `assets/style.css` with Microsoft 365 Light Fluent theme, dropzone, category chips, accordion, KPI cards, and data table styles.
- `index.php` and `post_tolet.php` to pre-select Bangladesh when it is the only country so all 8 divisions load immediately, with official Division / District / Upazila-Thana labels.
- `docs/backlog.md` marking Sprint 2 through Sprint 6 tasks complete.
- `.gitignore` and `AGENTS.md` to maintain `docs/codebase_map.md` as a git-ignored debugging reference and enforce plain human copy without em-dashes or AI footprints.

## 2026-12-11 - Project Initialization (Sprint 1)

### Added
- Initial flat PHP + MySQL + HTML/CSS/Vanilla JS repository structure (`index.php`, `details.php`, `post_tolet.php`, `login.php`, `register.php`, `logout.php`, `wallet.php`, `admin/`, `core/`, `assets/`).
- `.gitignore`, `README.md`, `AGENTS.md`, `docs/about_project.md`, `docs/srs.md`, and `docs/backlog.md`.
