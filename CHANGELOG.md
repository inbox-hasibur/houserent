# Changelog

All notable project changes for **HouseRent (`houserent.app`)** are tracked here.

## Unreleased

### Added
- `dev.bat` one-step launcher (`.\dev` in PowerShell or `dev` in CMD) that bypasses Windows Restricted execution policy and invokes `run.ps1`.
- `run.ps1` local runner script with `try/catch` error handling to link `C:\xampp\htdocs\houserent`, start XAMPP Apache/MySQL, and open `http://localhost/houserent/`.
- `CHANGELOG.md` to track changes across sprints.

### Updated
- `docs/backlog.md` and `docs/about_project.md` with the 4-level cascading location hierarchy (`Country -> Division -> City -> Area`), updated Sprint 1–7 checklist, and normalized table overview.
- `AGENTS.md` to require updating documentation + `CHANGELOG.md` and pushing to GitHub with natural 2–5 word commit messages after every development task.

## 2026-12-11 — Project Initialization (Sprint 1)

### Added
- Initial flat PHP + MySQL + HTML/CSS/Vanilla JS repository structure (`index.php`, `details.php`, `post_tolet.php`, `login.php`, `register.php`, `logout.php`, `wallet.php`, `admin/`, `core/`, `assets/`).
- `.gitignore`, `README.md`, `AGENTS.md`, `docs/about_project.md`, `docs/srs.md`, and `docs/backlog.md`.
