# PMIS Core — Full Build

Features:
- Core + Modules Manager + Projects
- Full CRUD: Companies, Projects (edit/delete), Users (edit/reset/delete), Project Members
- Left sidebar UI
- Role-based visibility via **capabilities**
- **Role Editor**: create/delete roles, toggle capabilities
- `users.role` is **VARCHAR(50)** → supports custom roles

## Setup
1. Create a MySQL/MariaDB DB (e.g., `pmis_core`).
2. Upload files to hosting.
3. Edit `config/db.php` with DB creds.
4. Open `/install.php` once. Default admin: `admin@example.com` / `admin@123`.
5. Login at `/login.php`.

## Modules
Upload `module.zip` at `/modules.php`. Manifest example:
```json
{
  "slug": "drawings",
  "name": "Drawings",
  "version": "1.0.0",
  "description": "Drawing register & revisions",
  "migrations": ["migrations/001_init.sql"]
}
```
