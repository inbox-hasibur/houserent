# AGENTS.md — Engineering & Workflow Guidelines

This repository is an **intern-friendly PHP + MySQL + HTML/CSS/Vanilla JS** web application (`houserent.app`). Every file and convention is intentionally kept flat, readable, and easy to explain during code reviews or practicum defenses.

## 1. Architecture & Simplicity Rules

- **Flat structure only:** Keep all pages in the root (`*.php`), admin tools in `admin/`, shared backend files in `core/`, frontend assets in `assets/`, and documentation in `docs/`.
- **Do NOT add** `api/`, `includes/`, `config/`, `modules/`, Composer dependencies, or frontend build tools (no npm/Vite/Webpack).
- **Readable code:** Write clear, well-commented procedural PHP and clean Vanilla JS that an intern can read top-to-bottom without hunting through abstractions.

## 2. Security & Coding Standards

- **Database access:** Always use **PDO with prepared statements** (`$pdo->prepare(...)` + bound parameters). Never concatenate user input into SQL strings.
- **Output escaping:** Always escape user-supplied or database-sourced output in HTML with `htmlspecialchars($value, ENT_QUOTES, 'UTF-8')` (or a shared helper in `core/functions.php`).
- **File uploads:** Validate MIME type, extension, and file size before saving signboard images to `assets/uploads/`.
- **Local secrets:** Keep any machine-specific credentials in `core/local_config.php` or `.env` (both ignored by `.gitignore`).

## 3. Git Commit Conventions

- Use **natural 2 to 5 word commit messages** in plain English.
- **NO prefixes or colons** (do NOT use `feat:`, `fix:`, `chore:`, `docs:`, etc.).
- Examples:
  - `initialize houserent project structure`
  - `add mysql schema and seeds`
  - `implement cascading location search`

## 4. Sprint & Documentation Sync

- After completing every sprint task:
  1. Mark the completed item `[x]` in `docs/backlog.md`.
  2. Update `docs/about_project.md` (and `README.md` if relevant) whenever files, tables, or setup instructions change.
- Before committing PHP changes, run `php -l` on modified `.php` files when PHP is available.
