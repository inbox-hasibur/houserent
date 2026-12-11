# AGENTS.md - Engineering & Workflow Guidelines

This repository is an **intern-friendly PHP + MySQL + HTML/CSS/Vanilla JS** web application (`houserent.app`). Every file and convention is intentionally kept flat, readable, and easy to explain during code reviews or practicum defenses.

## 1. Architecture & Simplicity Rules

- **Flat structure only:** Keep all pages in the root (`*.php`), admin tools in `admin/`, shared backend files in `core/`, frontend assets in `assets/`, and documentation in `docs/`.
- **Do NOT add** `api/`, `includes/`, `config/`, `modules/`, Composer dependencies, or frontend build tools (no npm/Vite/Webpack).
- **Readable code:** Write clear, well-commented procedural PHP and clean Vanilla JS that an intern can read top-to-bottom without hunting through abstractions.
- **Plain human copy:** Never use em-dashes, en-dashes, decorative emojis, or unnecessary horizontal divider lines in code, comments, UI text, or documentation.

## 2. Security & Coding Standards

- **Database access:** Always use **PDO with prepared statements** (`$pdo->prepare(...)` + bound parameters). Never concatenate user input into SQL strings.
- **Output escaping:** Always escape user-supplied or database-sourced output in HTML with `htmlspecialchars($value, ENT_QUOTES, 'UTF-8')` (or `e()` in `core/functions.php`).
- **File uploads:** Validate MIME type, extension, and file size before saving signboard images to `assets/uploads/`.
- **Local secrets:** Keep any machine-specific credentials in `core/local_config.php` or `.env` (both ignored by `.gitignore`).

## 3. Git Commit & Push Conventions

- **Always commit and push to GitHub** (`git push`) after completing each development task or feature.
- Use **natural, human-written 2 to 5 word commit messages** in plain lowercase English that clearly state what was built.
- **NO AI footprints, prefixes, or colons:** NEVER use `feat:`, `fix:`, `chore:`, `docs:`, `refactor:`, `style:`, `test:`, `build:`, `ci:`, or any colon `:` in commit messages.
- Good examples:
  - `login and registration`
  - `initialize houserent project structure`
  - `add mysql schema and seeds`
  - `implement cascading location search`
  - `add signboard ocr upload`

## 4. End-of-Task Documentation & Verification Sync

After completing **every** development task (before committing and pushing):
1. Mark the completed item(s) `[x]` in `docs/backlog.md`.
2. Add a brief note under `## Unreleased` in `docs/ChangeLog.md`.
3. Update `docs/about_project.md` (and `README.md` / `docs/srs.md` if relevant) whenever files, tables, or setup instructions change.
4. Regenerate `docs/codebase_map.md` (local/git-ignored) with the current file tree, file-to-file dependencies, function call chains, and frontend/backend code-level breakdown so any AI can debug issues from that single file.
5. Run `php -l` on all modified `.php` files when PHP is available to verify zero syntax errors.
6. Commit with a natural 2 to 5 word message and push to GitHub (`origin main`).
