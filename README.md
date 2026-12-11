# HouseRent (`houserent.app`)

> Digitizing the offline 70%+ To-Let signboard market through crowdsourced signboard photography, smart OCR auto-fill, and a clean map-free cascading search.

## The Problem

In major South Asian cities (such as Dhaka), **over 70% of affordable rentals never appear on online portals**. They are advertised only via paper or metal **"To-Let" signboards** taped to gates, walls, and utility poles. House hunters waste days walking neighborhood lanes, while online platforms recycle outdated broker listings.

## Key Features

- **Crowdsourced To-Let Signboards + OCR Auto-Fill:** Snap a photo of any street To-Let signboard; optical character recognition (`core/ocr.php`) extracts phone numbers, rent amounts, and key notes to pre-fill the listing form.
- **Auto-Merge & Auto-Restore:** Duplicate signboard uploads for the same phone number and location merge cleanly, and historical vacancies automatically **auto-restore** to active status if a new signboard sighting is reported.
- **Grayed-Out Historical Vacancy Archive:** Rented-out listings stay visible in a **grayed-out archive** so renters can gauge realistic neighborhood rents and track buildings that frequently open up.
- **Room & Godown ("Gudam") Sublets:** Dedicated support not only for full flats, but also single rooms, mess seats, and storage/godown ("Gudam") sublets.
- **Co-Tenant Team-Up:** Renters looking to split a larger apartment or share rent can team up directly on a listing.
- **Contributor Points Wallet:** Community scouts earn points for verified signboard uploads and status updates, redeemable via a transparent points wallet (`wallet.php`).
- **Map-Free Cascading Location Search:** Inspired by Idealista's crisp hierarchy, delivering fast cascading filters (**Country -> Division -> District/City -> Area/Upazila/Thana**) covering all 8 Divisions and 64 Districts of Bangladesh without heavy map API fees.

## Tech Stack

| Layer | Technology |
| :--- | :--- |
| **Frontend** | HTML5, CSS3, Vanilla JavaScript (Fetch API) |
| **Backend** | PHP 8+ (PDO prepared statements, procedural flat files) |
| **Database** | MySQL / MariaDB |
| **OCR Engine** | OCR.space API integration (`core/ocr.php`) with manual fallback |

## Project Structure

```text
houserent/
├── .gitignore
├── AGENTS.md
├── README.md
├── start                  # One-command local dev launcher (`php start`)
├── index.php              # Home & map-free cascading search + active/archived listings
├── details.php            # Signboard details, archive lifecycle & co-tenant team-up
├── post_tolet.php         # Upload To-Let signboard photo with OCR auto-fill
├── login.php              # User authentication
├── register.php           # New hunter / scout registration
├── logout.php             # Session termination
├── wallet.php             # Contributor points balance & payout requests
├── admin/
│   ├── index.php          # Moderation queue, signboard approval & payout reviews
│   └── locations.php      # Manage cascading Divisions, Districts/Cities & Areas
├── core/
│   ├── db.php             # PDO MySQL database connection
│   ├── functions.php      # Shared helpers, escaping, auth, upload & merge utilities
│   ├── ocr.php            # OCR extraction & phone/rent parser
│   ├── ajax.php           # JSON endpoints for cascading dropdowns & live actions
│   └── database.sql       # MySQL schema & Bangladesh 8-division location seeds
├── assets/
│   ├── style.css          # Microsoft 365 Light Fluent minimal white responsive UI
│   ├── script.js          # Cascading selects, dial/copy, OCR preview, archive & Team-Up handlers
│   ├── demo/              # Offline SVG signboard & room demo images
│   └── uploads/
│       └── .gitkeep       # Stores uploaded To-Let signboard photos
└── docs/
    ├── ChangeLog.md       # Project changelog across sprints
    ├── about_project.md   # Architecture, database overview & UI philosophy
    ├── srs.md             # Full Software Requirements Specification
    └── backlog.md         # 14-week Sprint 1 to 7 checklist & icebox
```

## Local Setup (XAMPP / Laragon)

1. **One-Command Run (`php start`):**
   - Run `php start` from the project root. It links `C:\xampp\htdocs\houserent`, starts XAMPP Apache & MySQL if needed, and opens `http://localhost/houserent/` (or falls back to PHP's built-in server if XAMPP isn't installed).
2. **Manual Setup (XAMPP / Laragon):**
   - **XAMPP:** Place or link inside `C:\xampp\htdocs\houserent`
   - **Laragon:** Place inside `C:\laragon\www\houserent`
   - Start Apache & MySQL from the control panel.
3. **Create Database:**
   - Open phpMyAdmin (`http://localhost/phpmyadmin`) and create a database named `houserent`.
   - Import `core/database.sql` into the `houserent` database.
4. **Configure Connection:**
   - Copy or create `core/local_config.php` (git-ignored) with your local DB credentials if different from `root` / empty password.
5. **Run in Browser:**
   - Visit `http://localhost/houserent/` (or `http://houserent.test` on Laragon).

## Documentation

- [Project Overview & Architecture](docs/about_project.md)
- [Software Requirements Specification (SRS)](docs/srs.md)
- [Sprint Backlog & Icebox](docs/backlog.md)
- [Changelog](docs/ChangeLog.md)
