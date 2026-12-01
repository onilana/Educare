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
  1. Stage the archive in the backend container. For an encrypted archive:
     ```bash
     set -eu
     docker compose -f docker-compose.prod.yml exec -T backend sh -c 'cat > /tmp/backup.dump.enc' < backup_file.dump.enc
     docker compose -f docker-compose.prod.yml exec -T backend php artisan backup:decrypt /tmp/backup.dump.enc /tmp/backup.dump
     ```
     `backup:decrypt` verifies the archive before decrypting it, removes any existing `/tmp/backup.dump` first, and exits nonzero on failure. It streams the established `BackupService` format: 16-byte IV, 32-byte HMAC-SHA256, then AES-256-CBC ciphertext. The key is `SHA-256(BACKUP_ENCRYPTION_KEY)`; the HMAC covers the IV followed by the ciphertext.

     For an unencrypted `.dump` archive, stage it instead:
     ```bash
     docker compose -f docker-compose.prod.yml exec -T backend sh -c 'cat > /tmp/backup.dump' < backup_file.dump
     ```
  2. Create the restore database in the PostgreSQL service, then stream the archive to `pg_restore`:
     ```bash
     docker compose -f docker-compose.prod.yml exec -T postgres sh -c 'createdb -U "$POSTGRES_USER" educare_lms_restore'
     docker compose -f docker-compose.prod.yml exec -T backend cat /tmp/backup.dump |
       docker compose -f docker-compose.prod.yml exec -T postgres sh -c 'pg_restore --clean --if-exists --no-owner --username="$POSTGRES_USER" --dbname=educare_lms_restore'
     ```
     PostgreSQL ports are not published in the production stack, so restore commands run in the `postgres` service. Keep `BACKUP_ENCRYPTION_KEY` available in the backend container and retain it with the archive; encrypted backups cannot be restored without it.
     The production Compose file does not declare a backend memory limit, and this checkout contains no representative production PostgreSQL archives or container memory measurements, so production-size headroom cannot be verified here. The restore command verifies and decrypts in 64 KiB chunks, so its working memory does not grow with archive size. A 32 MiB test archive was restored and hash-verified with PHP limited to 16 MiB; the regression test also covers a multi-chunk archive. This bounded-memory check does not establish production backup-size headroom.
- **Retention Pruning:** Scheduled daily via `routes/console.php` (`BACKUP_RETENTION_DAYS`, default 30 days).

## 3. Reproducible Production Deployment (`docker-compose.prod.yml`)
1. Clone repository cleanly and copy `.env.example` → `.env`.
2. Set production secrets in `.env`: `APP_KEY`, `DB_PASSWORD`, `INITIAL_ADMIN_EMAIL`, `INITIAL_ADMIN_USERNAME`, `INITIAL_ADMIN_PASSWORD`, `WORDPRESS_WEBHOOK_SECRET`, `BACKUP_ENCRYPTION_KEY`, and TLS certificates under `docker/nginx/certs/`.
3. **Upgrading an existing PostgreSQL volume (either Compose file):** Do not delete or recreate `postgres_data`. If it was initialized with the legacy `oni_lms` database and role, keep `DB_DATABASE=oni_lms` and `DB_USERNAME=oni_lms` in `.env`, and retain the existing role password as `DB_PASSWORD` before deploying. Compose passes these same values to the backend and PostgreSQL service; the PostgreSQL image will not rename a database or role in an existing volume. Back up the database first, then verify the backend can authenticate and inspect migrations with `docker compose -f docker-compose.prod.yml exec -T backend php artisan migrate:status` (omit `-f docker-compose.prod.yml` for the development stack). `pg_isready` alone only verifies server readiness, not application credentials. Fresh installations continue to use the `educare_lms` defaults.
4. Build and start production stack (multi-stage backend & frontend images; no local `vendor/` or `node_modules/` required; Postgres & Redis ports not published externally):
   ```bash
   docker compose -f docker-compose.prod.yml up -d --build
   docker compose -f docker-compose.prod.yml exec -T backend php artisan migrate --force
   ```
