# About the Project — HouseRent (`houserent.app`)

## 1. Project Overview

In cities across Bangladesh and South Asia, **more than 70% of affordable rental properties never get listed online**. Landlords and caretakers simply paste a paper **To-Let signboard** on the building gate, boundary wall, or nearby electric pole. As a result:

- **House Hunters** spend days walking street by street under heat or rain just to collect phone numbers.
- **Online Portals** mostly feature high-budget broker flats and recycled stale listings.
- **Neighborhood Market Transparency** is lost the moment a paper signboard is torn down.

**HouseRent (`houserent.app`)** solves this offline gap with a **crowdsourced To-Let signboard directory**. Everyday commuters and scouts snap photos of street To-Let boards, our OCR parser extracts phone numbers and rent clues, and house hunters browse verified listings—plus a **grayed-out historical vacancy archive**—through a fast, map-free cascading location search.

---

## 2. Core Wow Factors

1. **Crowdsourced Street Signboards + OCR Auto-Fill:** Photograph any paper/metal To-Let board; `core/ocr.php` extracts phone numbers and monthly rent to pre-fill the upload form in seconds.
2. **Smart Auto-Merge & Auto-Restore:** Uploading a board that matches an existing landlord phone + location merges cleanly as a fresh sighting. If that property was previously marked rented in the archive, the new sighting **auto-restores** it to active status.
3. **Grayed-Out Historical Vacancy Archive:** Rented properties are never deleted—they remain visible in a dimmed/grayed-out archive state so renters can check realistic historical rents and discover buildings that turn over frequently.
4. **Room & Godown ("Gudam") Sublets:** Beyond full family or bachelor flats, HouseRent explicitly categorizes single-room sublets, mess seats, and commercial/storage **Godown ("Gudam") sublets**.
5. **Co-Tenant Team-Up:** Renters who want to share a larger 3-bed flat can post or join a **Co-Tenant Team-Up** directly on a listing's details page.
6. **Contributor Points Wallet:** Community scouts earn verifiable points for valid signboard uploads and accurate status updates, tracked inside `wallet.php` with admin-reviewed payout requests.

---

## 3. Idealista-Inspired Map-Free UI Philosophy

Heavy interactive maps (Google Maps / Mapbox) are slow on budget mobile data, require paid API keys, and often suffer from inaccurate geocoding in dense alleyways (*goli*).

Inspired by **Idealista's clean hierarchical navigation**, HouseRent uses a **Map-Free Cascading Location Search**:

- **Level 1:** City / Division (e.g., *Dhaka*)
- **Level 2:** Area / Thana (e.g., *Mirpur*, *Dhanmondi*, *Mohammadpur*)
- **Level 3:** Sub-Area / Road / Block (e.g., *Mirpur 10*, *Road 9/A*, *Block C*)

This delivers sub-second filtering via lightweight `core/ajax.php` JSON queries, zero map API cost, and familiar local neighborhood naming.

---

## 4. Tech Stack

- **Frontend:** Semantic HTML5, CSS3 (custom properties/tokens, responsive Flexbox/Grid), Vanilla JavaScript (`fetch()` API).
- **Backend:** PHP 8+ in a flat, intern-friendly procedural layout (`PDO` with strict prepared statements, `htmlspecialchars()` output escaping, session-based auth).
- **Database:** MySQL / MariaDB (`core/database.sql`).
- **OCR Integration:** `core/ocr.php` (Tesseract CLI / OCR API hook with regex parsing for Bangladeshi phone numbers and BDT rent values).
- **Local Dev Environment:** XAMPP or Laragon (zero Node/Composer build steps).

---

## 5. System Architecture

```text
+-------------------------------------------------------------------+
|                        Browser (HTML / CSS / JS)                  |
|  - Cascading Location Filters & OCR Preview (assets/script.js)    |
+---------------------------------+---------------------------------+
                                  | HTTP / Fetch (JSON & FormData)
                                  v
+-------------------------------------------------------------------+
|                    PHP Application Layer (Flat Root)              |
|  Public Pages: index.php, details.php, post_tolet.php, wallet.php |
|  Auth Pages:   login.php, register.php, logout.php                |
|  Admin Pages:  admin/index.php, admin/locations.php               |
+---------------+-----------------+-----------------+---------------+
                |                 |                 |
                v                 v                 v
+-------------------+   +-------------------+   +-------------------+
|   core/ajax.php   |   |   core/ocr.php    |   | core/functions.php|
|  Cascading JSON   |   | Signboard Text &  |   | Auth, Escaping &  |
|  & Quick Actions  |   | Phone/Rent Parser |   | Points Utilities  |
+---------+---------+   +---------+---------+   +---------+---------+
          |                       |                       |
          +-----------------------+-----------------------+
                                  | PDO Prepared Statements
                                  v
+-------------------------------------------------------------------+
|                     MySQL Database (core/db.php)                  |
|  users | locations | listings | listing_sightings |               |
|  team_ups | point_transactions                                    |
+-------------------------------------------------------------------+
```

---

## 6. Core MySQL Table Overview

| Table | Responsibility |
| :--- | :--- |
| `users` | Stores House Hunters, Contributors/Scouts, and Admins along with `role` and cached `points_balance`. |
| `locations` | Hierarchical map-free geography (`id`, `parent_id`, `level` = city/area/sub_area, `name`). |
| `listings` | Core To-Let signboard records (`category`: Flat / Room / Godown Sublet, `rent_amount`, `contact_phone`, `status`: active / archived / pending / rejected, `photo_path`, `last_seen_at`). |
| `listing_sightings` | Logs each crowdsourced photo upload linked to a listing, storing OCR raw text and supporting duplicate merge & auto-restore. |
| `team_ups` | Co-Tenant Team-Up posts where hunters share budget, seat count, and preferences on a listing. |
| `point_transactions` | Immutable ledger of contributor point awards (`earned`) and payout requests (`redeem_pending`, `redeem_paid`, `redeem_rejected`). |

---

## 7. Future Scope

- **AI Multi-Website Rental Scraper & Aggregator:** Automated background worker (outside the core MVP) that scrapes public rental portals and Facebook group posts, normalizes addresses into the `locations` hierarchy, deduplicates by phone number against crowdsourced signboards, and surfaces unified search results.
- **Automated SMS / WhatsApp Expiry Check:** Periodic lightweight ping to verify if an older To-Let signboard is still vacant.
- **Bengali OCR Language Pack Tuning:** Enhanced `ben+eng` recognition for handwritten Bengali street signboards.

---

## 8. Exact Repository Folder Tree

```text
houserent/
├── .gitignore
├── AGENTS.md
├── README.md
├── index.php
├── details.php
├── post_tolet.php
├── login.php
├── register.php
├── logout.php
├── wallet.php
├── admin/
│   ├── index.php
│   └── locations.php
├── core/
│   ├── db.php
│   ├── functions.php
│   ├── ocr.php
│   ├── ajax.php
│   └── database.sql
├── assets/
│   ├── style.css
│   ├── script.js
│   └── uploads/
│       └── .gitkeep
└── docs/
    ├── about_project.md
    ├── srs.md
    └── backlog.md
```
