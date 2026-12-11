# Product Backlog & Sprint Checklist — HouseRent (`houserent.app`)

## 1. SRS Requirements Summary

| ID | Feature / Requirement | Actor(s) | Target Sprint |
| :--- | :--- | :--- | :--- |
| **REQ-01** | Flat repository scaffold, docs, `.gitignore` & coding standards | Team / Intern | Sprint 1 |
| **REQ-02** | MySQL schema, cascading location seeds, PDO & session authentication | All Users | Sprint 2 |
| **REQ-03** | Map-free cascading search (City → Area → Sub-Area) & category filters | House Hunter | Sprint 3 |
| **REQ-04** | Street To-Let photo upload & OCR auto-fill (`core/ocr.php`) | Contributor / Scout | Sprint 3 |
| **REQ-05** | Duplicate Auto-Merge, Grayed-Out Vacancy Archive & Auto-Restore | Hunter / Scout | Sprint 4 |
| **REQ-06** | Room & Godown ("Gudam") Sublet tagging & filtering | Hunter / Scout | Sprint 4 |
| **REQ-07** | Co-Tenant Team-Up board on listing details (`details.php`) | House Hunter | Sprint 5 |
| **REQ-08** | Contributor Points Wallet ledger & payout requests (`wallet.php`) | Contributor / Scout | Sprint 5 |
| **REQ-09** | Admin signboard moderation, payout approvals & location CRUD | System Admin | Sprint 6 |
| **REQ-10** | Security hardening, responsive UI polish & practicum defense prep | Team / Intern | Sprint 7 |

---

## 2. Modular Sprint Plan (14-Week Practicum Schedule)

### Sprint 1 — Project Initialization & Documentation (Weeks 1–2)
- [x] Configure `.gitignore` (uploads, `.env`, `core/local_config.php`, OS & editor files)
- [x] Create root `README.md` and `AGENTS.md`
- [x] Scaffold flat root PHP stubs (`index.php`, `details.php`, `post_tolet.php`, `login.php`, `register.php`, `logout.php`, `wallet.php`)
- [x] Scaffold `admin/` stubs (`admin/index.php`, `admin/locations.php`)
- [x] Scaffold `core/` (`db.php`, `functions.php`, `ocr.php`, `ajax.php`, `database.sql`) and `assets/` (`style.css`, `script.js`, `uploads/.gitkeep`)
- [x] Author `docs/about_project.md`, `docs/srs.md`, and `docs/backlog.md`
- [x] Verify all PHP stubs compile cleanly (`php -l`)

### Sprint 2 — Database Schema & Authentication (Weeks 3–4)
- [ ] Write full MySQL schema & initial Dhaka/BD cascading location seed data in `core/database.sql`
- [ ] Implement real PDO connection & error handling in `core/db.php`
- [ ] Build session helpers, CSRF/escaping helpers, and role guards in `core/functions.php`
- [ ] Implement user registration (`register.php`), login (`login.php`), and logout (`logout.php`)

### Sprint 3 — Cascading Search & OCR Signboard Upload (Weeks 5–6)
- [ ] Implement cascading location JSON endpoints in `core/ajax.php`
- [ ] Build map-free City → Area → Sub-Area search bar & listing cards in `index.php` + `assets/script.js`
- [ ] Implement secure image upload handling in `post_tolet.php` (`assets/uploads/`)
- [ ] Implement OCR extraction & phone/rent regex parsing in `core/ocr.php` with live form auto-fill

### Sprint 4 — Archive, Auto-Merge, Auto-Restore & Sublets (Weeks 7–8)
- [ ] Implement duplicate signboard detection (normalized phone + location) and Auto-Merge into `listing_sightings`
- [ ] Implement Auto-Restore logic when a new sighting matches an `archived` listing
- [ ] Build `details.php` with signboard photo, sighting timeline, and "Report Rented" workflow
- [ ] Add Grayed-Out Historical Vacancy Archive styling and toggle in `index.php` & `assets/style.css`
- [ ] Add full category support and filtering for **Flat**, **Room**, and **Godown ("Gudam") Sublet**

### Sprint 5 — Co-Tenant Team-Up & Contributor Wallet (Weeks 9–10)
- [ ] Build Co-Tenant Team-Up submission and listing feed inside `details.php`
- [ ] Award points automatically upon verified signboard approval and confirmed status updates
- [ ] Implement `wallet.php` displaying points balance, transaction history, and payout request form

### Sprint 6 — Admin Moderation, Locations & Payouts (Weeks 11–12)
- [ ] Enforce admin role protection across `admin/index.php` and `admin/locations.php`
- [ ] Build signboard moderation queue (Approve / Reject / Merge) in `admin/index.php`
- [ ] Build contributor payout request review (Mark Paid / Reject) in `admin/index.php`
- [ ] Build City → Area → Sub-Area management CRUD in `admin/locations.php`

### Sprint 7 — QA, Security Hardening & Final Polish (Weeks 13–14)
- [ ] Audit all SQL queries for strict PDO prepared statements and all views for `htmlspecialchars()` escaping
- [ ] Test image upload validation, role access boundaries, and edge cases across mobile & desktop widths
- [ ] Polish Idealista-inspired CSS layout in `assets/style.css`
- [ ] Finalize documentation updates and prepare practicum demo dataset

---

## 3. Future Backlog / Icebox

- [ ] **AI Multi-Website Rental Scraper & Aggregator:** Automated scraper + LLM/regex normalizer that ingests external rental posts, maps them to `locations`, deduplicates against crowdsourced signboards, and surfaces unified search results.
- [ ] **Bengali Handwritten OCR Enhancement:** Custom `ben+eng` model/rules for handwritten wall notices.
- [ ] **SMS / WhatsApp Vacancy Ping:** Periodic automated check to ask landlords if an older To-Let board is still vacant.
- [ ] **Bookmark / Saved Search Alerts:** Notify House Hunters when a new To-Let board appears in a watched Sub-Area.
