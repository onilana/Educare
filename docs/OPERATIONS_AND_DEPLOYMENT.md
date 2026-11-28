# Edu Care — Operations, Backup/Restore & Production Deployment

## 1. Sanctum Token & Session Security
- **First-party SPA (`frontend/`):** Uses stateful Sanctum cookie/session authentication (`credentials: 'include'`) with CSRF protection (`/sanctum/csrf-cookie`).
- **Personal Access Tokens:** Finite lifetime controlled by `SANCTUM_TOKEN_EXPIRATION` in `backend/config/sanctum.php` (default `480` minutes / 8 hours).

## 2. PostgreSQL Backup, Verification & Restore Drill
- **Manual / Scheduled Backup:**
  ```bash
  php artisan backup:database
  ```
  Executes `pg_dump --format=custom`, optionally encrypts with `BACKUP_ENCRYPTION_KEY`, and verifies integrity via `pg_restore --list`.
- **Verify Existing Backup:**
  ```
  POST /api/v1/backups/{filename}/verify   (Super Admin only)
  ```
- **Restore Drill (into clean test/staging DB):**
  ```bash
  # Decrypt if .enc, then restore using pg_restore:
  pg_restore --clean --if-exists --no-owner -h postgres -U oni_lms -d oni_lms_restore <backup_file.dump>
  ```
- **Retention Pruning:** Scheduled daily via `routes/console.php` (`BACKUP_RETENTION_DAYS`, default 30 days).

## 3. Reproducible Production Deployment (`docker-compose.prod.yml`)
1. Clone repository cleanly and copy `.env.example` → `.env`.
2. Set production secrets in `.env`: `APP_KEY`, `DB_PASSWORD`, `INITIAL_ADMIN_EMAIL`, `INITIAL_ADMIN_USERNAME`, `INITIAL_ADMIN_PASSWORD`, `WORDPRESS_WEBHOOK_SECRET`, `BACKUP_ENCRYPTION_KEY`, and TLS certificates under `docker/nginx/certs/`.
3. Build and start production stack (multi-stage backend & frontend images; no local `vendor/` or `node_modules/` required; Postgres & Redis ports not published externally):
   ```bash
   docker compose -f docker-compose.prod.yml up -d --build
   docker compose -f docker-compose.prod.yml exec -T backend php artisan migrate --force
   ```
