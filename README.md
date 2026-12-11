# ADYPU Project Pulse — Project Status Dashboard

The project status dashboard for **Ajeenkya D Y Patil University, Pune**, styled like the ADYPU Daybook and Research Audit portals: ADYPU crest, red header and IBM Plex Sans.

Project leads sign in with a login emailed to their official mail ID and post a 1-minute weekly update. The dashboard shows every project's **completion %, status, responsible person, expected deadline, days left, forecast finish date, health score and last update**.

## Features
- **Portfolio Pulse**: one 0–100 health score for the whole university
- **Health score per project**, with reasons (behind schedule, forecast slip, blocked, no update for 7+ days)
- **Deadline forecast**: predicts the finish date from real progress speed and flags "+12 d late" early
- **Needs attention** list with a one-click **Nudge ✉** email to the responsible person, plus **Remind all quiet projects**
- **Deadline radar** (next 30 days), **Runway** timeline view, **Board** view by status, school-wise cards
- Weighted **milestones** (completion % is calculated automatically), a **progress vs plan** chart and a **confidence meter** 😟→😄
- Weekly update with blockers, next steps, help needed and an evidence link, plus the full update timeline
- **Report / PDF** (print layout) and **Excel (CSV)** export, dark mode, mobile-friendly
- Roles: **admin** (manages everything) · **viewer** (Deans/VC see everything) · **member** (sees and updates own projects)

## Deploy

> GitHub Pages cannot run PHP. Use **Render** (like the Research Audit portal) or upload the files to **fast-page**.

### Option A — Render (Docker)
1. Render → **New → Web Service** → connect `adypuadmission/ProjectStatus` → Runtime **Docker** → Free plan.
2. Add **Environment Variables**:

| Name | Value |
|---|---|
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | your cloud MySQL (the same free MySQL as Research Audit works; tables are prefixed `pp_`) |
| `DB_SSL` | `1` if your cloud MySQL requires SSL |
| `APP_URL` | e.g. `https://adypu-project-status.onrender.com` (no trailing slash) |
| `ADMIN_EMAIL` | `associatedeanacademic@adypu.edu.in` |
| `SMTP_USER`, `SMTP_PASS` | Gmail address + 16-character **App password** (for emailing logins and reminders) |

3. Deploy, then open **`/install.php`** once to set the admin password. The installer locks itself afterwards.

### Option B — fast-page (or any PHP + MySQL hosting)
Upload all files into a folder (e.g. `projects/`), fill in `config.php`, then open `install.php`.

## First steps after install
1. **Admin → People & logins**: add faculty one by one or bulk paste (`Name, email, School, Designation`). Each person gets a login by email.
2. **+ New project**: title, school, category, priority, responsible person, start date, expected deadline, milestones.
3. Responsible persons sign in, set their own password and post weekly updates.

If the host blocks email, nothing breaks: the admin screen shows the temporary password so you can share it on WhatsApp. Use **Resend login** once mail works.

## Files
`config.php` settings (or environment variables) · `lib.php` database, login, email, health/forecast engine, layout · `index.php` dashboard (Overview / Runway / Board) · `project.php` project detail and weekly update · `mine.php` member home · `admin.php` projects, people, reminders · `export.php` CSV · `login.php`, `account.php`, `install.php` · `assets/` CSS, JS, ADYPU crest and logo · `Dockerfile` for Render.

Requires PHP 8.0+ with PDO MySQL.
