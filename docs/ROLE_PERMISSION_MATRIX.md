# Edu Care — Role & Permission Matrix

| Role (`roles.name`) | Scope | Granted Permissions |
|---|---|---|
| `super_admin` | Platform-wide | Universal override via `Gate::before` + `User::hasPermission()` + bulk-enroll overwrite authority |
| `college_admin` | Institution-wide | All seeded permissions (`users.*`, `academic.*`, `courses.*`, `lessons.*`, `assignments.*`, `exams.*`, `question_banks.manage`, `attendance.*`, `certificates.*`) |
| `principal` | Institution oversight | `users.view`, `academic.view`, `academic.manage`, `courses.view`, `lessons.view`, `assignments.view`, `exams.view`, `attendance.view`, `certificates.view`, `certificates.manage` |
| `hod` | Assigned department | `dept_admin` permissions + `courses.update`, `academic.manage` |
| `dept_admin` | Assigned department | `teacher` permissions + `users.view`, `users.create`, `courses.create`, `courses.enroll` |
| `teacher` | Assigned courses | `academic.view`, `courses.view`, `courses.create`, `courses.update`, `lessons.view`, `lessons.manage`, `assignments.view`, `assignments.manage`, `assignments.grade`, `exams.view`, `exams.manage`, `exams.grade`, `attendance.view`, `attendance.mark` |
| `student` | Own records & enrolled courses | `academic.view`, `courses.view`, `lessons.view`, `assignments.view`, `assignments.submit`, `exams.view`, `exams.attempt`, `attendance.view`, `certificates.view`, `certificates.claim` |
| `non_teaching_staff` | Explicitly granted support only | `users.view`, `academic.view`, `courses.view`, `attendance.view` |
| `support_staff` | Legacy alias for support staff | `users.view`, `academic.view`, `courses.view`, `attendance.view` |
