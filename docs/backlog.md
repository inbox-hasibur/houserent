# 📋 HouseRent — Product Backlog & Sprint Tracker

> **Domain Target:** `houserent.app`  
> **Tech Stack:** HTML5, CSS3, Vanilla JS, PHP 8 (PDO), MySQL  
> **Status Legend:** `[x]` Done | `[ ]` Pending

---

## Section 1: Core Requirements Summary (SRS Checklist)
1. **Map-Free Cascading Search:** Country → Division → City → Area dropdowns + Idealista-style horizontal cards (`index.php`).
2. **All Rental Categories:** Family Flat, Bachelor, Office, **Room/Seat Sublet**, and **Godown/Warehouse ("Gudam") Sublet**.
3. **Crowdsourced To-Let Upload & OCR:** Signboard photo + optional building/room photos, auto OCR phone detection with manual edit fallback (`post_tolet.php`, `core/ocr.php`).
4. **Grayed-Out Vacancy Archive & Smart Auto-Restore:** Never delete rented posts; show age badge (*"4 months ago"*), allow grayed-out browsing, and auto-merge/reactivate when a new signboard photo matches the same phone & area or a vacancy is reported (`details.php`, `core/functions.php`).
5. **Co-Tenant "Team-Up":** Start or join room-splitting groups right on any listing detail page (`details.php`).
6. **Contributor Points & Reward Wallet:** Earn points for verified uploads/details/reports and request MFS percentage payouts (`wallet.php`).
7. **Admin Panel:** Moderate listings/reports, manage locations dynamically, and approve payouts (`admin/index.php`, `admin/locations.php`).

---

## Section 2: Modular Sprint Plan (Aligned with 14-Week Practicum Gantt Chart)

### Sprint 1 — Ideation, Planning & Project Initialization (Weeks 1–2)
- [x] Initialize simplified `houserent/` repository folder structure (`.gitignore`, root PHP skeletons, `admin/`, `core/`, `assets/`, `docs/`).
- [x] Create `README.md`, `docs/about_project.md`, `docs/srs.md`, and `docs/backlog.md`.
- [ ] Design ER Diagram (ERD) and Data Flow Diagram (DFD) for practicum documentation.

### Sprint 2 — Database Schema & Authentication Foundation (Weeks 3–4)
- [x] Write `core/database.sql` with all normalized MySQL tables (`users`, `locations`, `listings`, `listing_images`, `team_ups`, `team_up_requests`, `status_reports`, `point_transactions`, `payout_requests`).
- [x] Seed `core/database.sql` with Bangladesh locations (`Bangladesh → Dhaka → Dhaka City → Uttara, Mirpur, Dhanmondi, Mohammadpur, Badda, Aftab Nagar, Banani`) plus 1 sample global country (`Spain → Catalonia → Barcelona`) to prove global expandability.
- [x] Implement `core/db.php` (PDO connection with prepared statements) and `core/functions.php` (session helpers, auth/RBAC guards, shared header & footer UI).
- [x] Build `register.php`, `login.php`, and `logout.php` using `password_hash()` / `password_verify()` and role assignment (`user`, `contributor`, `admin`).

### Sprint 3 — Idealista-Style Browsing, Cascading Filters & Listing Details (Weeks 5–6)
- [ ] Build responsive two-column UI in `assets/style.css` (left filter sidebar + right horizontal property cards + clean mobile layout).
- [ ] Implement cascading location endpoint in `core/ajax.php` (`action=locations`) and dynamic dropdown loader in `assets/script.js` (`Country → Division → City → Area`).
- [ ] Build `index.php` search & filter queries (location, category incl. Room Sublet & Godown Sublet, Min–Max rent, bedrooms, sort by Most Recent / Lowest Rent).
- [ ] Build `details.php` displaying signboard + building/room photo gallery, specs, location breadcrumb, and AJAX **"View Phone / Call"** reveal button.

### Sprint 4 — Crowdsourced To-Let Upload, OCR & Smart Auto-Merge (Weeks 7–8)
- [ ] Build `post_tolet.php` upload form with cascading locations, category selector (incl. Sublet & Godown Sublet), mandatory signboard photo, optional building/room photos, and secure image validation (`jpg/png/webp`, max size).
- [ ] Implement `core/ocr.php` (lightweight PHP cURL OCR phone-number extractor + regex Bangladesh/international phone parser + graceful manual input fallback).
- [ ] Wire live photo preview + `"Scan Phone from Signboard"` AJAX button (`core/ajax.php?action=ocr_scan`) in `assets/script.js`.
- [ ] Implement duplicate phone + area detection in `core/functions.php`: automatically merge newly uploaded photos/details into matching `grayed_out` listings and reactivate them to `active`.

### Sprint 5 — Grayed-Out Archive Lifecycle & Co-Tenant Team-Up (Weeks 9–10)
- [ ] Implement **"Mark as Rented"** action via `core/ajax.php` (`action=mark_rented`) storing reports in `status_reports` and transitioning listings to `grayed_out` with `marked_rented_at`.
- [ ] Add relative age badges (*"Marked rented 4 months ago"*) and **"Show Grayed-Out / Past Listings"** filter toggle on `index.php`.
- [ ] Implement **"Report Vacant Again"** action on grayed-out listings (`details.php`) for restoration review.
- [ ] Build **Co-Tenant Team-Up** section on `details.php`: create a Team-Up group (slots needed, rent split per person, note) and send/accept Team-Up join requests via `core/ajax.php`.

### Sprint 6 — Contributor Points Wallet & Admin Panel (Weeks 11–12)
- [ ] Implement Points Engine in `core/functions.php` (credit points on approved uploads: base points for signboard + bonus for extra photos/details + micro-points for verified reports).
- [ ] Build `wallet.php` displaying contributor's uploaded posts, points balance, transaction history, and MFS (bKash/Nagad) payout request form.
- [ ] Build `admin/index.php` (RBAC-protected): approve/reject pending uploads, verify rented/restore reports, inspect OCR merges, and approve/mark Paid on payout requests.
- [ ] Build `admin/locations.php` (RBAC-protected): CRUD panel to add/edit Countries, Divisions, Cities, and Areas dynamically.

### Sprint 7 — QA Testing, Seeded Demo & Live Deployment (Weeks 13–14)
- [ ] Run end-to-end QA across all roles (Tenant, Contributor, Admin), security audit (XSS escaping via `htmlspecialchars()`, PDO prepared statements, file upload safety).
- [ ] Prepare rich demo seed data (active listings, 4-month grayed-out listings, sublet/godown examples, Team-Up groups) for viva demonstration.
- [ ] Deploy live to LAMP/cPanel (`houserent.app`) and finalize Practicum Report & Presentation Slides.

---

## Section 3: Future Backlog / Icebox (Post-Practicum)
- [ ] **AI Multi-Website Rental Scraper & Aggregator:** Scrape external rental websites using AI-based scrapers, deduplicate by phone/location, and merge into HouseRent's unified search index.
- [ ] **WhatsApp / Call-Log Helper & Saved Alerts:** Notify users when a new To-Let signboard is uploaded in their saved area.
- [ ] **Multi-Language Toggle (Bangla / English):** One-click Bangla & English UI switching.
