# HouseRent (`houserent.app`) - Project Overview, Tech Stack & Architecture

## 1. Problem Statement & Core Idea
Finding a home, office, sublet, or storage space in Bangladesh is exhausting and inefficient. Although several property portals exist, **over 70% of real rental vacancies never appear online** because traditional landlords are often unfamiliar with digital platforms and simply hang physical **"To-Let"** signboards outside their gates.

House hunters end up walking under harsh weather for days, circling the same lanes to collect gate phone numbers, calling already-rented flats, or paying expensive broker ("media") fees.

**HouseRent** solves this practical gap through a simple, community-powered rental directory across Bangladesh (covering all 8 Divisions, 64 Districts / Metro Cities, and local Upazilas/Thanas, while remaining structured for future expansion):

1. **Crowdsourced Physical "To-Let" Capture:** Anyone walking past a To-Let signboard (tenants, students, passersby, or local media/scouts) snaps a photo of the signboard (plus optional building/room photos) and posts it by location.
2. **Grayed-Out Historical Archive (Never Delete):** When a caller discovers a flat was already rented, they mark it as **Rented**. Instead of deleting it, the listing turns **Grayed Out** with a timestamp (e.g., *"Marked rented 4 months ago"*). If active listings are scarce in an area, users can toggle grayed-out records to predict upcoming vacancies and call landlords proactively.
3. **Smart Auto-Restore & OCR Phone Merge:** When a new To-Let photo is uploaded, OCR extracts the landlord's phone number. If that phone number already exists in the area as a grayed-out post, HouseRent merges the new photos and automatically restores the listing to **Active** (users can also report when a previously grayed-out unit becomes vacant again).
4. **Sublet & Godown ("Gudam") Sublet Support:** Unlike standard property sites that ignore sublets, HouseRent supports **Room Sublets**, **Seat/Bachelor Sublets**, **Office Sublets**, and **Warehouse / Godown (Gudam) Sublets** for small businesses and e-commerce sellers.
5. **Co-Tenant "Team-Up" System:** If a house hunter finds an ideal 2- or 3-room flat/office that is too large or costly alone, they can start or join a **Team-Up** directly on the listing page (e.g., *"2 people splitting a 2-room flat"*) and share the rent together.
6. **Contributor Points & Reward Wallet:** Scouts and contributors earn points for uploading verified signboard photos, extra interior pictures, and status updates, redeemable for a percentage cash reward via MFS (bKash/Nagad).

## 2. UI/UX Design Philosophy (Microsoft 365 Light Fluent + Idealista Layout)
Inspired by **Idealista's** clean two-column layout paired with a calm **Microsoft 365 Light Fluent** minimal white theme (`#FAFAFC` canvas, `#FFFFFF` cards, `#0F6CBD` Fluent Blue accent):
- **Left Filter Panel:** Replaces complex GIS maps with clean cascading location dropdowns (`Country -> Division -> District/City -> Area/Upazila/Thana`), plus filters for **Property Type** (Flat/Home, Bachelor, Office, Room Sublet, Godown/Warehouse Sublet), **Min-Max Rent**, **Bedrooms**, and a toggle **"Show Grayed-Out / Past Listings"**.
- **Right Listing Feed:** Clean horizontal property cards showing signboard/building thumbnails, rent, room specs, status badge (`Active` or `Marked rented X months ago`), **"View Phone"**, **"Mark Rented"**, and **"Team-Up"** indicators.

## 3. Technology Stack
Designed to be beginner-friendly, zero-build-step, and easy to deploy on standard hosting (XAMPP/Laragon locally, cPanel/LAMP in production):
- **Frontend:** HTML5, CSS3 (Single clean responsive `assets/style.css`), Vanilla JavaScript (`assets/script.js` using Fetch API for dynamic dropdowns & inline actions).
- **Backend:** PHP 8.x (Clean procedural/helper-based architecture with **PDO Prepared Statements** for SQL injection protection and **PHP Sessions + `password_hash()`** for authentication).
- **Database:** MySQL / MariaDB (Normalized relational tables with indexed phone number & location lookups).
- **Lightweight Signboard OCR:** Simple PHP `cURL` call in `core/ocr.php` connecting to OCR.space free-tier API with instant manual phone-number entry fallback.

## 4. Simple System Architecture

```text
[ Browser: HTML + CSS + Vanilla JS ]
        |
        +-- Page Requests -------> Root PHP Pages (index.php, details.php, post_tolet.php, wallet.php, admin/)
        |                                     |
        +-- Dynamic Actions -----> core/ajax.php (Cascading locations, OCR, Mark Rented, Restore, Team-Up)
                                              |
                                              v
                       core/functions.php + core/ocr.php (Auth, Upload, OCR, Merge, Points)
                                              |
                                              v
                                 core/db.php (MySQL PDO Connection)
                                              |
                                              v
                                      [ MySQL Database ]
```

## 5. Core MySQL Table Overview

| Table | Responsibility |
| :--- | :--- |
| `users` | Stores `user`, `contributor`, and `admin` accounts, hashed passwords, and points balance. |
| `locations` | Cascading map-free hierarchy (`Country -> Division -> District/City -> Area/Upazila`). |
| `listings` | Core To-Let records (category incl. Room Sublet & Godown Sublet, rent, phone, `active` / `grayed_out` / `pending` status, `marked_rented_at`). |
| `listing_images` | Signboard and optional building/room photos attached to each listing (including merged sightings). |
| `team_ups` & `team_up_requests` | Co-Tenant Team-Up groups, rent-split slots, and join requests on listings. |
| `status_reports` | User reports for marking listings rented or reporting grayed-out units vacant again. |
| `point_transactions` & `payout_requests` | Contributor points ledger and MFS (bKash/Nagad) payout requests. |

## 6. Future Scope
- **AI Multi-Website Rental Scraper & Aggregator:** Scrape external rental websites using AI-based scrapers, deduplicate by phone/location, and merge into HouseRent's unified search index.
- **WhatsApp / Call-Log Helper & Saved Alerts:** Notify users when a new To-Let signboard is uploaded in their saved area.
- **Multi-Language Toggle (Bangla / English):** One-click Bangla & English UI switching.

## 7. Exact Repository Folder Tree

```text
houserent/
├── .gitignore
├── AGENTS.md
├── README.md
├── start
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
│   ├── demo/
│   │   └── *.svg
│   └── uploads/
│       └── .gitkeep
└── docs/
    ├── ChangeLog.md
    ├── about_project.md
    ├── srs.md
    └── backlog.md
```
