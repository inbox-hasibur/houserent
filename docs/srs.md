# Software Requirements Specification (SRS) — HouseRent (`houserent.app`)

**Version:** 1.0  
**Project:** HouseRent — Crowdsourced Offline To-Let Signboard Platform  
**Technology Stack:** HTML5, CSS3, Vanilla JavaScript, PHP 8+ (PDO), MySQL  

---

## Acronyms & Definitions

| Term | Meaning |
| :--- | :--- |
| **SRS** | Software Requirements Specification |
| **To-Let** | Physical vacancy notice/signboard placed on gates, walls, or poles |
| **OCR** | Optical Character Recognition (extracting text from signboard photos) |
| **Godown ("Gudam")** | Ground-floor or commercial storage/warehouse space available for sublet |
| **Auto-Merge** | Combining a duplicate signboard upload with an existing record by phone & location |
| **Auto-Restore** | Automatically changing an archived listing back to `active` upon a new confirmed sighting |
| **PDO** | PHP Data Objects (database abstraction layer supporting prepared statements) |
| **XSS** | Cross-Site Scripting |

---

## 1. Description

HouseRent (`houserent.app`) is a web-based rental discovery platform built to digitize the **70%+ offline To-Let signboard market**. Instead of relying on expensive interactive maps or broker-only listings, HouseRent empowers everyday **Contributors/Scouts** to photograph physical street To-Let boards, uses **OCR** to extract phone numbers and rent details, prevents clutter through **Auto-Merge & Auto-Restore**, preserves historical pricing inside a **Grayed-Out Vacancy Archive**, supports **Room & Godown ("Gudam") Sublets**, enables **Co-Tenant Team-Up**, and rewards scouts via a **Contributor Points Wallet**.

### Actors & Stakeholders

| Actor / Stakeholder | Role Description | Primary Pages Used |
| :--- | :--- | :--- |
| **House Hunter / Tenant** | Browses active and archived To-Let boards using map-free cascading filters, views signboard details, reports rented units, and joins Co-Tenant Team-Ups. | `index.php`, `details.php`, `login.php`, `register.php` |
| **Contributor / Scout** | Captures and uploads street To-Let signboard photos, verifies OCR-extracted fields, earns points for approved sightings, and requests payouts. | `post_tolet.php`, `wallet.php`, `index.php`, `details.php` |
| **System Administrator** | Moderates uploaded signboards, resolves duplicates, manages the cascading City → Area → Sub-Area directory, and approves/rejects payout requests. | `admin/index.php`, `admin/locations.php` |

---

## 2. Project Requirements

### 2.1 House Hunter / Tenant Requirements

- **Functional — Map-Free Cascading Location Search (`index.php`, `core/ajax.php`):**
  - Users shall filter listings sequentially by **City → Area → Sub-Area** without loading third-party map libraries.
  - Selecting a parent location shall dynamically populate child locations via `core/ajax.php`.
  - Users shall filter by category (**Flat**, **Room**, **Godown / Gudam Sublet**), maximum monthly rent, and keyword.
- **Functional — Signboard Details (`details.php`):**
  - Clicking a listing card shall display the full signboard photo, landlord/caretaker phone number, rent, location hierarchy, category, and sighting timestamps.
- **Functional — Grayed-Out Historical Vacancy Archive (`index.php`, `details.php`):**
  - Listings marked as rented (`archived`) shall remain searchable and visually distinct (grayed-out card styling with an `Archived / Rented` badge) so hunters can benchmark neighborhood prices.
  - Logged-in hunters/scouts may flag an active listing as rented (pending verification or threshold).
- **Functional — Co-Tenant Team-Up (`details.php`):**
  - Logged-in hunters shall be able to post a Team-Up request on an active flat/room listing specifying seats needed, target budget split, and a short note, and view other interested co-tenants.
- **Non-Functional — Mobile Readability & Speed:**
  - Listing pages shall remain usable on 3G/4G mobile viewports without horizontal scrolling and with minimal asset weight.

### 2.2 Contributor / Scout Requirements

- **Functional — OCR Signboard Upload (`post_tolet.php`, `core/ocr.php`):**
  - Logged-in contributors shall upload a JPEG/PNG/WebP To-Let signboard photo (with client preview and server validation).
  - `core/ocr.php` shall scan the uploaded image and auto-fill detected phone numbers and rent numbers into the submission form for user confirmation before saving.
- **Functional — Sublet & Godown ("Gudam") Support (`post_tolet.php`):**
  - Contributors shall tag each board as **Full Flat**, **Room / Seat Sublet**, or **Godown ("Gudam") Sublet**.
- **Functional — Duplicate Auto-Merge & Auto-Restore (`post_tolet.php`, `core/functions.php`):**
  - When an uploaded signboard matches an existing record (normalized phone number + sub-area/address), the system shall **auto-merge** it as a new sighting in `listing_sightings` rather than creating a duplicate listing.
  - If the matched listing was previously `archived`, the system shall **auto-restore** its status to `active` and update `last_seen_at`.
- **Functional — Contributor Points Wallet (`wallet.php`):**
  - Contributors shall view their current points balance, itemized transaction history (uploads approved, status confirmations), and submit a payout/redemption request once above the minimum threshold.
- **Non-Functional — Upload Security:**
  - Server-side upload handling shall verify MIME type, allowed extension, and file size (`<= 5 MB`) and generate safe filenames inside `assets/uploads/`.

### 2.3 System Administrator Requirements

- **Functional — Moderation Queue (`admin/index.php`):**
  - Admins shall review newly submitted or flagged signboards and mark them **Approve (Active)** or **Reject**, triggering automatic contributor point awards upon approval.
- **Functional — Cascading Location Management (`admin/locations.php`):**
  - Admins shall create, rename, and organize **Cities**, **Areas**, and **Sub-Areas** used in search and upload dropdowns.
- **Functional — Payout Management (`admin/index.php`):**
  - Admins shall review pending wallet redemption requests and mark them **Paid** or **Rejected** with an audit note.
- **Non-Functional — Access Control & Data Integrity:**
  - All `admin/*` pages shall enforce authenticated `admin` role checks before rendering or mutating data.
  - All database queries shall use **PDO prepared statements** and all rendered outputs shall use `htmlspecialchars()` escaping.

### 2.4 System-Wide Non-Functional Requirements

- **Simplicity & Maintainability:** Flat PHP + MySQL + HTML/CSS/Vanilla JS codebase with zero external build tools or complex frameworks.
- **Security:** Passwords hashed with `password_hash()` (`PASSWORD_DEFAULT`) and verified with `password_verify()`; session regeneration on login.
- **Portability:** Runs directly on standard XAMPP or Laragon PHP 8+ and MySQL 8+/MariaDB setups.

---

## 3. Future Scope

1. **AI Multi-Website Rental Scraper / Aggregator:** Scheduled AI-assisted aggregator that collects public rental listings from external portals and social feeds, normalizes them into HouseRent's cascading locations, deduplicates against street signboards, and displays unified market coverage.
2. **Bengali + English Handwritten OCR Tuning:** Custom post-processing dictionary for mixed Bengali/English street boards.
3. **Automated Vacancy Re-Verification:** Periodic SMS/WhatsApp confirmation prompt for listings older than 30 days.

---

## 4. 14-Week Practicum Sprint Plan

| Sprint | Weeks | Focus Area & Key Deliverables |
| :--- | :--- | :--- |
| **Sprint 1** | Weeks 1–2 | Project setup, `.gitignore`, `README.md`, `AGENTS.md`, flat folder/stub scaffolding, `docs/` (`about_project.md`, `srs.md`, `backlog.md`). |
| **Sprint 2** | Weeks 3–4 | MySQL schema (`core/database.sql`), seed locations, PDO connection (`core/db.php`), shared helpers (`core/functions.php`), authentication (`register.php`, `login.php`, `logout.php`). |
| **Sprint 3** | Weeks 5–6 | Map-free cascading location search (`index.php`, `core/ajax.php`), To-Let signboard upload (`post_tolet.php`), OCR text/phone/rent extraction (`core/ocr.php`). |
| **Sprint 4** | Weeks 7–8 | Duplicate detection & Auto-Merge, Grayed-Out Historical Vacancy Archive (`index.php`, `details.php`), Auto-Restore on new sighting, Room & Godown ("Gudam") Sublet filters. |
| **Sprint 5** | Weeks 9–10 | Co-Tenant Team-Up feature (`details.php`), Contributor Points Wallet ledger & payout request flow (`wallet.php`). |
| **Sprint 6** | Weeks 11–12 | Admin dashboard (`admin/index.php`) for signboard moderation & payout approvals, Admin cascading location CRUD (`admin/locations.php`). |
| **Sprint 7** | Weeks 13–14 | End-to-end QA, security audit (PDO, XSS escaping, upload validation), responsive CSS polish (`assets/style.css`), final practicum documentation & demo prep. |
