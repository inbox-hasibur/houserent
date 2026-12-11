# Changelog

All notable project changes for **HouseRent (`houserent.app`)** are tracked here.

## Unreleased

### Added
- `start` CLI script so running `php start` links XAMPP `htdocs`, starts Apache & MySQL, opens `http://localhost/houserent/`, or falls back to PHP's built-in server (`try/catch` guarded).
- `docs/ChangeLog.md` to track changes across sprints.

### Removed
- `dev.bat` and `run.ps1` to keep only the single `start` file in the project root.

### Updated
- `.gitignore` to ignore the local `docs/Codebase map, Dependencies & Knowledge graph.md` file.
- `AGENTS.md` to regenerate `docs/Codebase map, Dependencies & Knowledge graph.md` after every development change alongside the docs sync steps.
- `docs/backlog.md` and `docs/about_project.md` with the 4-level cascading location hierarchy (`Country -> Division -> City -> Area`), updated Sprint 1–7 checklist, and normalized table overview.
- `AGENTS.md` to require updating documentation + `docs/ChangeLog.md` and pushing to GitHub with natural 2–5 word commit messages after every development task.

## 2026-12-11 — Project Initialization (Sprint 1)

### Added
- Initial flat PHP + MySQL + HTML/CSS/Vanilla JS repository structure (`index.php`, `details.php`, `post_tolet.php`, `login.php`, `register.php`, `logout.php`, `wallet.php`, `admin/`, `core/`, `assets/`).
- `.gitignore`, `README.md`, `AGENTS.md`, `docs/about_project.md`, `docs/srs.md`, and `docs/backlog.md`.
