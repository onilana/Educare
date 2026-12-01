# Edu Care — Learning Management System

**Edu Care** is a full-stack academic Learning Management System built with **React + TypeScript + Vite** (`frontend/`) and **Laravel 12 + PHP 8.4** (`backend/`), supporting both **Docker (PostgreSQL + Redis + Nginx)** and **Shared Hosting / DirectAdmin (MySQL/MariaDB + Apache/LiteSpeed)**.

Edu Care is an independent modular monolith and remains completely isolated from any external WordPress database (`oni_lana`), communicating only via signed HMAC-SHA256 SSO assertions and REST APIs.

---

## Architecture

| Layer | Technology |
|---|---|
| **Frontend** | React, TypeScript, Vite |
| **Backend** | Laravel 12, PHP 8.4+ (`/api/v1` REST API) |
| **Databases** | PostgreSQL 16 (Docker/VPS) or MySQL / MariaDB (Shared/DirectAdmin) |
| **Cache, Sessions & Queues** | Redis 7 (Docker/VPS) or `database` driver (Shared Hosting) |
| **Authentication** | Laravel Sanctum (stateful HttpOnly cookies for SPA + finite-TTL Bearer tokens) |
| **Authorization** | Laravel Policies, `Gate::before` (`super_admin` override), Middleware & Form Requests |
| **File Storage** | Private `local` or S3-compatible object storage (AWS S3 / Cloudflare R2 / MinIO) |
| **Web Server & Containers** | Nginx (`docker-compose.yml` / `docker-compose.prod.yml`) or Apache/LiteSpeed |

---

## Academic Hierarchy & Institutional Configuration

Edu Care models a 3-tier academic hierarchy (`config/lms.php`):

1. **Level:** `PG` (Postgraduate), `UG` (Undergraduate), `Diploma`, `Certificate`
2. **Parent Programme:** e.g., *Master of Arts*, *Master of Science*, *Master of Commerce*, *Bachelor of Arts*, *Bachelor of Science*, *Bachelor of Commerce*, *Bachelor of Education (B.Ed.)*
3. **Department:** e.g., *History*, *Political Science*, *Zoology*, *Botany*, *Physics*, *Chemistry*, *Management*, *Commerce*, *Education*

### Configured Institutional Policies (`backend/config/lms.php`)
- **Attendance shortage threshold:** `75%` (`LMS_ATTENDANCE_THRESHOLD`)
- **Grading scale:** Letter grades (`A+`, `A`, `B+`, `B`, `C`, `D`, `F`) + 10-point CGPA (`LMS_GRADING_SCALE`)
- **Student self-unenrolment:** Disabled (`LMS_STUDENT_SELF_UNENROLL=false`); only authorized administrators can unenrol students.
- **Attachments disk:** Private `local` or `s3` (`LMS_ATTACHMENTS_DISK`)

---

## Roles & Permissions

Edu Care supports 9 institutional roles (see [docs/ROLE_PERMISSION_MATRIX.md](docs/ROLE_PERMISSION_MATRIX.md)):

- `super_admin` — Universal override (`Gate::before`), bulk-enroll overwrite authority, backups, audit logs, WordPress config
- `college_admin` — Institution-wide user, academic, course, enrolment, and certificate administration
- `principal` — Institutional academic oversight, approvals, and reports
- `hod` — Department academic oversight, courses, staff, and students
- `dept_admin` — Department-level user, course, and enrolment management
- `teacher` — Assigned courses, lessons, assignments, grading, exams, and attendance
- `student` — Enrolled courses, lessons, submissions, exams, own attendance, and certificates
- `non_teaching_staff` / `support_staff` — Explicitly granted administrative/support modules only

---

## Authentication & Security Controls

- **Username or Email Login:** Every user has a unique `username` (auto-generated or custom) and `email`, and can sign in with either.
- **Default Super Admin (local/initial setup):**
  - Username: `admin` | Email: `admin@educare.edu`
  - Configure `INITIAL_ADMIN_PASSWORD` in `.env` before running `RoleAndPermissionSeeder`.
- **Forced Password Change (`must_change_password`):** Enforced by backend `EnsurePasswordChanged` middleware (`403` on all business API routes until changed) as well as the frontend modal.
- **Private Media & Assignment Storage:** Course/lesson attachments and student submissions are stored on private `local`/`s3` disks and streamed only through authorized endpoints (`GET /api/v1/lessons/{lesson}/attachment`, `GET /api/v1/courses/{course}/attachment`, `GET /api/v1/submissions/{submission}/attachment`).
- **WordPress SSO Security:** Cryptographic HMAC-SHA256 verification of issuer, audience, expiry, email verification, active account status, and replay nonces (`throttle:10,1`).

---

## Implemented Modules

- **Portals:** Student Portal, Teacher Portal, Department/HoD Dashboard, Administration Portal
- **User Management:** Individual CRUD, `@username` support, Super Admin overwrite authority, bulk CSV/Excel user import (`bulk_enrollment_template.xlsx`)
- **Academic Management:** Levels (`PG`/`UG`/`Diploma`/`Certificate`), Parent Programmes, Departments, Academic Sessions, Semesters, Batches
- **Courses & Learning Content:** Course creation with PDF, DOCX, Excel, Image, Video upload & YouTube/Vimeo/Loom embedder; auto-provisioned sections & lessons; progress tracking
- **Assignments & Submissions:** Private uploads, submission receipts, teacher grading & feedback
- **Examinations & Question Bank:** Role- and course-scoped question banks, timed exam attempts, auto/manual grading
- **Attendance:** Course-scoped sessions, bulk marking, student attendance summaries & shortage tracking
- **Certificates, Live Classes, Announcements & Notifications, Analytics & CSV Exports, AI Learning Assistant, Audit Logs**
- **Multi-Server Database Backups:** Supports PostgreSQL (`pg_dump`), MySQL/MariaDB (`mysqldump` + pure-PHP PDO fallback), and SQLite, with optional AES-256-CBC + HMAC encryption (`BACKUP_ENCRYPTION_KEY`) and integrity verification (`POST /api/v1/backups/{filename}/verify`)

---

## Quick Start (Local Docker Development)

1. **Configure `.env`:**
   ```bash
   cp .env.example .env
   docker compose config
   ```
   Set `APP_KEY`, `DB_PASSWORD`, `INITIAL_ADMIN_EMAIL`, `INITIAL_ADMIN_USERNAME`, and `INITIAL_ADMIN_PASSWORD`.

2. **Start services:**
   ```bash
   docker compose up -d --build
   ```
   - Frontend: `http://localhost:5173`
   - API Health Check: `http://localhost:8080/api/v1/health`

3. **Run migrations & seeders:**
   ```bash
   docker compose exec -T backend php artisan key:generate
   docker compose exec -T backend php artisan migrate --force
   docker compose exec -T backend php artisan db:seed --class=RoleAndPermissionSeeder --force
   docker compose exec -T backend php artisan db:seed --class=AcademicSeeder --force
   ```

### Useful Docker Commands

```bash
docker compose down                  # Stop services
docker compose logs -f               # Stream logs
docker compose exec backend sh       # Backend shell
docker compose exec frontend sh      # Frontend shell
```

---

## Bulk User Enrollment Template

Use `bulk_enrollment_template.xlsx` in the repository root (tabs: `README`, `Students`, `Teachers`, `Admins`, `Mixed_Bulk`), or regenerate it anytime:

```bash
node generate_bulk_template.js
```

---

## Deployment & Documentation

- **Full Deployment & Hosting Migration Guide (DirectAdmin/Shared Hosting & Docker VPS):** [docs/DEPLOYMENT_GUIDE.md](docs/DEPLOYMENT_GUIDE.md)
- **Operations, Backup/Restore Drills & Production Stack:** [docs/OPERATIONS_AND_DEPLOYMENT.md](docs/OPERATIONS_AND_DEPLOYMENT.md)
- **Role & Permission Matrix:** [docs/ROLE_PERMISSION_MATRIX.md](docs/ROLE_PERMISSION_MATRIX.md)
- **Architecture Notes:** [docs/architecture.md](docs/architecture.md)

---

## Testing & Verification

```bash
# Backend automated test suite (PHPUnit)
cd backend && ./vendor/bin/phpunit

# Frontend TypeScript check & production build
cd ../frontend && npm run build
```

---

## Project Structure

```text
educare-lms/
├── backend/
│   ├── app/Http/Controllers/Api/V1/
│   ├── app/Http/Middleware/
│   ├── app/Http/Requests/
│   ├── app/Http/Resources/
│   ├── app/Models/
│   ├── app/Policies/
│   ├── app/Services/
│   ├── config/
│   ├── database/migrations/ & seeders/
│   ├── routes/
│   └── tests/Feature/
├── frontend/
│   ├── src/api/
│   ├── src/components/
│   ├── src/context/
│   └── src/types/
├── docker/nginx/
├── docs/
├── docker-compose.yml
├── docker-compose.prod.yml
├── generate_bulk_template.js
└── bulk_enrollment_template.xlsx
```
