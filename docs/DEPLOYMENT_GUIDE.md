# Edu Care LMS — Complete Deployment & Migration Guide

This guide covers:
1. **Initial Production Deployment on Shared Hosting (MilesWeb Stellar / DirectAdmin — Without Docker)**
2. **Production Deployment on a VPS / Cloud Server (With Docker + PostgreSQL + Redis)**
3. **Deploying Updates After Code Changes**
4. **Changing Hosting (Shared ↔ Shared, or Shared → Docker VPS)**
5. **Deploying to Another Separate Domain**

---

## 1. Deployment on MilesWeb Stellar (DirectAdmin — Without Docker)

Example setup:
- Existing WordPress site: `https://mectedu.co.in` (stays completely separate and untouched)
- Edu Care Frontend: `https://lms.mectedu.co.in`
- Edu Care Backend API: `https://api.mectedu.co.in`

### Step 1.1: Prepare DirectAdmin
1. **Subdomains & SSL:**
   - In DirectAdmin, create subdomains **`lms.mectedu.co.in`** and **`api.mectedu.co.in`**.
   - Issue **Let's Encrypt SSL** certificates for both subdomains.
2. **PHP Version & Extensions:**
   - Go to **Select PHP Version** (or **Domain Setup → PHP Version Selector**) and set **PHP 8.4**.
   - Ensure these extensions are enabled: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `zip`, `curl`, `gd`.
3. **Separate MySQL Database:**
   - Go to **MySQL Management** and create a **new** database and user (e.g. `educare_lms`).
   - **Never** share the WordPress database.

### Step 1.2: Push Latest Code from Your PC
From `E:\educare-lms`:
```powershell
git add .
git commit -m "chore: ready for Edu Care production deployment"
git push origin main
```

### Step 1.3: Clone & Configure Backend in DirectAdmin Terminal
Open **DirectAdmin → Terminal**:
```bash
cd ~/domains/mectedu.co.in
git clone https://github.com/onilana/educare-lms.git educare-app

cd educare-app/backend
composer install --no-dev --optimize-autoloader

cp .env.example .env
nano .env
```

Set these values in `educare-app/backend/.env`:
```env
APP_NAME="Edu Care"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.mectedu.co.in
FRONTEND_URL=https://lms.mectedu.co.in

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=your_mysql_db
DB_USERNAME=your_mysql_user
DB_PASSWORD=your_mysql_password

CACHE_STORE=database
SESSION_DRIVER=database
QUEUE_CONNECTION=database
SESSION_DOMAIN=.mectedu.co.in
SANCTUM_STATEFUL_DOMAINS=lms.mectedu.co.in,api.mectedu.co.in

LMS_ATTENDANCE_THRESHOLD=75
LMS_GRADING_SCALE=letter_and_10pt_cgpa
LMS_STUDENT_SELF_UNENROLL=false
LMS_ATTACHMENTS_DISK=local

INITIAL_ADMIN_EMAIL=admin@educare.edu
INITIAL_ADMIN_USERNAME=admin
INITIAL_ADMIN_PASSWORD=Educare@2026
```

Initialize Laravel:
```bash
php artisan key:generate
php artisan migrate --force
php artisan db:seed --class=RoleAndPermissionSeeder --force
php artisan config:cache
php artisan route:cache
```

### Step 1.4: Point `api.mectedu.co.in` Document Root
- In DirectAdmin, point **`api.mectedu.co.in`**'s document root to:
  `~/domains/mectedu.co.in/educare-app/backend/public`
  *(Or if DirectAdmin fixed the subdomain folder to `public_html/api`, remove that empty folder and symlink it: `ln -s ~/domains/mectedu.co.in/educare-app/backend/public ~/domains/mectedu.co.in/public_html/api`.)*


###
1. If oni.mectedu.co.in is your LMS Frontend `(https://oni.mectedu.co.in)`
Put your cloned repo at: `~/domains/oni.mectedu.co.in/educare-app`
Upload frontend/dist/* + .htaccess into: ~/domains/oni.mectedu.co.in/public_html/
Then for your API domain (api.mectedu.co.in, which has ~/domains/api.mectedu.co.in/public_html), point its public_html to educare-app/backend/public:
bash
rm -rf ~/domains/api.mectedu.co.in/public_html
ln -s ~/domains/oni.mectedu.co.in/educare-app/backend/public ~/domains/api.mectedu.co.in/public_html
2. If oni.mectedu.co.in is your Backend API (https://oni.mectedu.co.in)
Then yes, replace its public_html with a shortcut to backend/public:
bash
rm -rf ~/domains/oni.mectedu.co.in/public_html
ln -s ~/domains/oni.mectedu.co.in/educare-app/backend/public ~/domains/oni.mectedu.co.in/public_html
And upload frontend/dist/* + .htaccess to your frontend domain's public_html (e.g. lms.mectedu.co.in).

Rule of thumb:

Frontend domain's public_html → frontend/dist/* + .htaccess
API domain's public_html → points to .../educare-app/backend/public

####

### Step 1.5: Build & Upload Frontend (`lms.mectedu.co.in`)
On your PC in PowerShell:
```powershell
cd E:\educare-lms\frontend
$env:VITE_API_BASE_URL="https://api.mectedu.co.in/api/v1"; npm.cmd run release:patch
```
Upload everything inside `E:\educare-lms\frontend\dist\` to the document root of **`lms.mectedu.co.in`**, and create `.htaccess` inside `lms.mectedu.co.in`'s folder:
```apache
RewriteEngine On
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^ index.html [L]
```

### Step 1.6: Set Up 1-Minute Scheduler Cron
In **DirectAdmin → Cron Jobs**, add:
```bash
* * * * * /usr/local/bin/php /home/YOUR_DA_USER/domains/mectedu.co.in/educare-app/backend/artisan schedule:run >/dev/null 2>&1
```

### Step 1.7: First Login Verification
1. Visit `https://api.mectedu.co.in/api/v1/health` → confirm HTTP `200`.
2. Visit `https://lms.mectedu.co.in` and sign in with `admin` / `admin@educare.edu` and `Educare@2026`.
3. Change the initial Super Admin password when prompted.

---

## 2. Deployment on a VPS / Cloud Server (With Docker)

Use this when deploying to any Linux VPS (Ubuntu 22.04/24.04) with Docker + Docker Compose v2.

### Step 2.1: Server & SSL
1. Point your domain DNS `A` record(s) to the VPS IP.
2. Open firewall ports **`80`** and **`443`** only (keep `5432` and `6379` closed).
3. Place TLS certificates at:
   - `./docker/certs/fullchain.pem`
   - `./docker/certs/privkey.pem`

### Step 2.2: Build & Configure
```bash
git clone https://github.com/onilana/educare-lms.git edu-care
cd edu-care
cp .env.example .env
nano .env
```
Set production values in `.env`:
```env
APP_NAME="Edu Care"
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:...   # generate with: php artisan key:generate --show
APP_URL=https://lms.yourdomain.com
FRONTEND_URL=https://lms.yourdomain.com
SANCTUM_STATEFUL_DOMAINS=lms.yourdomain.com
VITE_API_BASE_URL=https://lms.yourdomain.com/api/v1

DB_CONNECTION=pgsql
DB_HOST=postgres
DB_PORT=5432
DB_DATABASE=educare_lms
DB_USERNAME=educare_lms
DB_PASSWORD=strong_postgres_password

CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis

BACKUP_ENCRYPTION_KEY=strong_backup_encryption_key
INITIAL_ADMIN_EMAIL=admin@educare.edu
INITIAL_ADMIN_USERNAME=admin
INITIAL_ADMIN_PASSWORD=strong_admin_password
```

Build frontend & vendor, then launch Docker production stack (`docker-compose.prod.yml`):
```bash
cd frontend && npm ci && npm run build && cd ..
cd backend && composer install --no-dev --optimize-autoloader && cd ..

docker compose -f docker-compose.prod.yml up -d --build
docker compose -f docker-compose.prod.yml exec -T backend php artisan migrate --force
docker compose -f docker-compose.prod.yml exec -T backend php artisan db:seed --class=RoleAndPermissionSeeder --force
```

---

## 3. Pushing Code Updates to Live Clients

### Without Docker (DirectAdmin / Shared)
- **If only backend changed:**
  ```bash
  cd ~/domains/mectedu.co.in/educare-app
  git pull origin main
  cd backend
  composer install --no-dev --optimize-autoloader
  php artisan migrate --force
  php artisan optimize:clear
  php artisan config:cache
  php artisan route:cache
  ```
- **If frontend changed:**
  Rebuild `frontend/dist` on your PC with `VITE_API_BASE_URL` and upload the new `dist/` files (keep `.htaccess`).

### With Docker (VPS)
```bash
git pull origin main
cd frontend && npm ci && npm run build && cd ..
docker compose -f docker-compose.prod.yml up -d --build
docker compose -f docker-compose.prod.yml exec -T backend php artisan migrate --force
docker compose -f docker-compose.prod.yml exec -T backend php artisan optimize:clear
```

---

## 4. Changing Hosting

Always back up these **three** things before migrating:
1. `backend/.env` (especially `APP_KEY`)
2. Your database dump (`.sql` or `.dump`)
3. `backend/storage/app/private/` (uploaded course/lesson/assignment files)

### Scenario A: Shared Hosting → Another Shared Hosting (Without Docker)
1. Export MySQL database from old host (`mysqldump` or DirectAdmin **MySQL Management → Download**).
2. Import `.sql` into the new host's MySQL database.
3. Copy `educare-app/backend/` (including `storage/app/private/`) and `frontend/dist/` to the new host.
4. Update `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` in `backend/.env`.
5. Set up the subdomain document roots, SSL, and 1-minute `artisan schedule:run` cron job.
6. Run `php artisan optimize:clear && php artisan config:cache && php artisan route:cache`.

### Scenario B: Shared Hosting (MySQL) → VPS (With Docker + PostgreSQL + Redis)
1. On the new VPS, clone the repo and start `docker-compose.prod.yml` (Section 2).
2. Update `.env` from `mysql`/`database` to `pgsql`/`redis` (`DB_HOST=postgres`, `DB_PORT=5432`, `CACHE_STORE=redis`, `SESSION_DRIVER=redis`, `QUEUE_CONNECTION=redis`).
3. Run `php artisan migrate --force` to create the PostgreSQL schema.
4. Migrate data from your MySQL `.sql` dump into PostgreSQL (e.g. using `pgloader`).
5. Copy `backend/storage/app/private/` from the old host to the VPS `backend/storage/app/private/`.

### Scenario C: Docker VPS → Another Docker VPS
1. Create a fresh backup (`php artisan backup:database`) and copy `backend/.env`, `backend/storage/app/private/`, `docker/certs/`, and the `.dump` file to the new VPS.
2. Start `docker-compose.prod.yml` on the new VPS (`up -d --build`).
3. Restore the PostgreSQL dump using `pg_restore --clean --if-exists --no-owner -U educare_lms -d educare_lms <backup.dump>`.
4. Point DNS to the new VPS IP.

---

## 5. Deploying to Another Separate Domain

Example: deploying a separate instance or moving to `portal.newcollege.edu` + `api.newcollege.edu`.

1. **Create a new, separate database** on the target host (never share databases between separate institutions/domains).
2. **Update `backend/.env`:**
   ```env
   APP_URL=https://api.newcollege.edu
   FRONTEND_URL=https://portal.newcollege.edu
   SESSION_DOMAIN=.newcollege.edu
   SANCTUM_STATEFUL_DOMAINS=portal.newcollege.edu,api.newcollege.edu
   ```
   *(If using a single domain via Docker Nginx, set all three to `https://portal.newcollege.edu` / `portal.newcollege.edu`.)*
3. **Rebuild the Frontend** with the new API URL (required whenever the API domain changes):
   ```powershell
   cd E:\educare-lms\frontend
   $env:VITE_API_BASE_URL="https://api.newcollege.edu/api/v1"; npm.cmd run build
   ```
4. **Issue SSL** for the new domain/subdomains and run:
   ```bash
   php artisan migrate --force
   php artisan db:seed --class=RoleAndPermissionSeeder --force
   php artisan optimize:clear
   php artisan config:cache
   php artisan route:cache
   ```
