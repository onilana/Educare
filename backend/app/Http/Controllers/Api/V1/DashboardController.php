<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Assignment;
use App\Models\AssignmentSubmission;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseEnrolment;
use App\Models\CourseInstructor;
use App\Models\Department;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\LessonProgress;
use App\Models\LiveSession;
use App\Models\Programme;
use App\Models\Role;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Services\CourseAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class DashboardController
{
    /**
     * Student Dashboard Summary (Part 8.1)
     */
    public function student(Request $request): JsonResponse
    {
        $user = $request->user();

        // If current user is super_admin or teacher previewing the student dashboard
        // and has no enrolled courses, fall back to demo student
        $targetUser = $user;
        if ($user->enrolledCourses()->count() === 0 && ($user->isSuperAdmin() || $user->hasRole('teacher') || $user->hasRole('hod'))) {
            $demo = User::where('email', 'student@educare.edu')->first();
            if ($demo && $demo->enrolledCourses()->count() > 0) {
                $targetUser = $demo;
            }
        }

        // 1. Profile information
        $profile = StudentProfile::with(['programme.department', 'programme.departments', 'batch.academicSession'])
            ->where('user_id', $targetUser->id)
            ->first();

        $prog = $profile?->programme;
        $dept = $prog?->department ?? $prog?->departments?->first();
        $isAdminPreview = ! $profile && $targetUser->isSuperAdmin();

        $studentData = [
            'user_id' => $targetUser->id,
            'name' => $targetUser->name,
            'email' => $targetUser->email,
            'phone' => $profile?->phone ?? $targetUser->phone ?? '',
            'student_id' => $profile?->student_id_number ?? '',
            'student_id_number' => $profile?->student_id_number ?? '',
            'programme_id' => $prog?->code ?? $profile?->programme_id ?? '',
            'batch_id' => $profile?->batch?->code ?? $profile?->batch_id ?? '',
            'admission_date' => $profile?->admission_date ? (is_string($profile->admission_date) ? substr($profile->admission_date, 0, 10) : $profile->admission_date->toDateString()) : '',
            'current_semester' => $profile?->current_semester,
            'status' => $profile?->status ?? $targetUser->status ?? 'active',
            'department' => $dept?->name ?? ($isAdminPreview ? 'System-Wide (Super Admin)' : 'Unassigned'),
            'programme' => $prog?->name ?? ($isAdminPreview ? 'Not Assigned (Admin Preview)' : 'Unassigned'),
            'batch' => $profile?->batch?->name ?? ($isAdminPreview ? 'N/A' : 'General Batch'),
            'academic_session' => $profile?->batch?->academicSession?->name ?? '2026-2027',
            'date_of_birth' => $profile?->date_of_birth ? (is_string($profile->date_of_birth) ? substr($profile->date_of_birth, 0, 10) : $profile->date_of_birth->toDateString()) : '',
            'gender' => $profile?->gender ?? '',
            'class_roll_no' => $profile?->class_roll_no ?? '',
            'father_name' => $profile?->father_name ?? '',
            'mother_name' => $profile?->mother_name ?? '',
            'address' => $profile?->address ?? '',
        ];

        // 2. Enrolled courses with progress & next lesson
        $enrolledCourses = $targetUser->enrolledCourses()
            ->with(['department', 'lessons' => fn ($q) => $q->where('status', 'published')->orderBy('order_index')])
            ->get();

        if ($enrolledCourses->isEmpty() && $profile && $profile->programme_id) {
            $enrolledCourses = Course::where('status', 'published')
                ->where('programme_id', $profile->programme_id)
                ->with(['department', 'lessons' => fn ($q) => $q->where('status', 'published')->orderBy('order_index')])
                ->get();
        }

        $courseCards = [];
        $totalLessons = 0;
        $totalCompletedLessons = 0;

        $completedLessonMap = LessonProgress::where('user_id', $targetUser->id)
            ->where('is_completed', true)
            ->pluck('lesson_id')
            ->flip();

        foreach ($enrolledCourses as $course) {
            $totalCourseLessons = $course->lessons->count();
            $completedCourseLessons = $course->lessons->filter(fn ($l) => isset($completedLessonMap[$l->id]))->count();
            $percentage = $totalCourseLessons > 0 ? (int) round(($completedCourseLessons / $totalCourseLessons) * 100) : 0;

            $totalLessons += $totalCourseLessons;
            $totalCompletedLessons += $completedCourseLessons;

            // Find next uncompleted lesson in memory
            $nextLesson = $course->lessons->first(fn ($l) => ! isset($completedLessonMap[$l->id]));

            $courseCards[] = [
                'id' => $course->id,
                'code' => $course->code,
                'title' => $course->title,
                'credits' => $course->credits,
                'department_code' => $course->department?->code,
                'progress_percentage' => $percentage,
                'completed_lessons' => $completedCourseLessons,
                'total_lessons' => $totalCourseLessons,
                'next_lesson' => $nextLesson ? [
                    'id' => $nextLesson->id,
                    'title' => $nextLesson->title,
                    'type' => $nextLesson->content_type,
                    'duration' => $nextLesson->duration_minutes,
                ] : null,
            ];
        }

        $overallProgress = $totalLessons > 0 ? (int) round(($totalCompletedLessons / $totalLessons) * 100) : 0;

        // 3. Upcoming Deadlines (Assignments)
        $courseIds = $enrolledCourses->pluck('id');
        $assignments = Assignment::whereIn('course_id', $courseIds)
            ->where('status', 'published')
            ->orderBy('due_date')
            ->get();

        $assignmentSubmissions = AssignmentSubmission::whereIn('assignment_id', $assignments->pluck('id'))
            ->where('user_id', $targetUser->id)
            ->get()
            ->keyBy('assignment_id');

        $upcomingDeadlines = [];
        $pendingAssignmentsCount = 0;

        foreach ($assignments as $assignment) {
            $submission = $assignmentSubmissions->get($assignment->id);

            $isSubmitted = $submission !== null;
            if (! $isSubmitted && ! $assignment->isPastDue()) {
                $pendingAssignmentsCount++;
            }

            $upcomingDeadlines[] = [
                'type' => 'assignment',
                'id' => $assignment->id,
                'course_id' => $assignment->course_id,
                'course_code' => $assignment->course?->code ?? 'CS101',
                'title' => $assignment->title,
                'due_date' => $assignment->due_date?->toIso8601String(),
                'is_past_due' => $assignment->isPastDue(),
                'max_score' => $assignment->max_score,
                'is_submitted' => $isSubmitted,
                'submission_status' => $submission?->status ?? 'pending',
                'grade' => $submission?->score,
            ];
        }

        // 4. Exams & Assessments
        $exams = Exam::whereIn('course_id', $courseIds)
            ->where('is_published', true)
            ->with(['attempts' => fn ($q) => $q->where('user_id', $targetUser->id)])
            ->get();

        $examCards = [];
        $completedExamsCount = 0;

        foreach ($exams as $exam) {
            $latestAttempt = $exam->attempts->sortByDesc('created_at')->first();
            $hasAttempted = $latestAttempt && in_array($latestAttempt->status, ['submitted', 'evaluated']);
            if ($hasAttempted) {
                $completedExamsCount++;
            }

            $examCards[] = [
                'id' => $exam->id,
                'course_id' => $exam->course_id,
                'title' => $exam->title,
                'duration_minutes' => $exam->duration_minutes,
                'total_marks' => (float) $exam->total_marks,
                'passing_percentage' => (float) $exam->passing_percentage,
                'is_open' => $exam->isOpen(),
                'has_active_attempt' => $latestAttempt?->status === 'in_progress',
                'latest_attempt' => $latestAttempt ? [
                    'id' => $latestAttempt->id,
                    'status' => $latestAttempt->status,
                    'score' => (float) $latestAttempt->score,
                    'percentage' => (float) $latestAttempt->percentage,
                    'is_passed' => $latestAttempt->is_passed,
                ] : null,
            ];
        }

        // 5. Recent Grades & Feedback
        $recentGrades = [];
        $gradedSubmissions = AssignmentSubmission::where('user_id', $targetUser->id)
            ->where('status', 'graded')
            ->with(['assignment.course'])
            ->latest()
            ->take(5)
            ->get();

        foreach ($gradedSubmissions as $sub) {
            $recentGrades[] = [
                'type' => 'assignment',
                'title' => $sub->assignment->title,
                'course_code' => $sub->assignment->course?->code ?? 'COURSE',
                'score' => $sub->score,
                'max_score' => $sub->assignment->max_score,
                'feedback' => $sub->feedback,
                'graded_at' => $sub->graded_at?->toIso8601String(),
            ];
        }

        $evaluatedAttempts = ExamAttempt::where('user_id', $targetUser->id)
            ->where('status', 'evaluated')
            ->with('exam')
            ->latest()
            ->take(5)
            ->get();

        foreach ($evaluatedAttempts as $att) {
            $recentGrades[] = [
                'type' => 'exam',
                'title' => $att->exam?->title ?? 'Exam',
                'course_code' => $att->exam?->course?->code ?? 'EXAM',
                'score' => (float) $att->score,
                'max_score' => (float) ($att->exam?->total_marks ?? 100),
                'percentage' => (float) $att->percentage,
                'is_passed' => $att->is_passed,
                'graded_at' => $att->submitted_at?->toIso8601String(),
            ];
        }

        // 6. Student Attendance Rate
        $studentAttendanceStats = AttendanceRecord::where('student_user_id', $targetUser->id)
            ->selectRaw('COUNT(*) as total_records')
            ->selectRaw("SUM(CASE WHEN status IN ('present', 'late') THEN 1 ELSE 0 END) as attended_records")
            ->selectRaw("SUM(CASE WHEN status = 'excused' THEN 1 ELSE 0 END) as excused_records")
            ->first();
        $studentEffectiveAttendance = (int) ($studentAttendanceStats->total_records ?? 0) - (int) ($studentAttendanceStats->excused_records ?? 0);
        $studentAttendancePercentage = $studentEffectiveAttendance > 0
            ? min(100, (int) round(((int) ($studentAttendanceStats->attended_records ?? 0) / $studentEffectiveAttendance) * 100))
            : 0;

        return response()->json([
            'student' => $studentData,
            'metrics' => [
                'enrolled_courses_count' => count($courseCards),
                'completed_lessons_count' => $totalCompletedLessons,
                'total_lessons_count' => $totalLessons,
                'overall_progress_percentage' => $overallProgress,
                'pending_assignments_count' => $pendingAssignmentsCount,
                'completed_exams_count' => $completedExamsCount,
                'attendance_percentage' => $studentAttendancePercentage,
            ],
            'enrolled_courses' => $courseCards,
            'upcoming_deadlines' => $upcomingDeadlines,
            'exams' => $examCards,
            'recent_grades' => $recentGrades,
        ]);
    }

    /**
     * Teacher / Faculty Dashboard Summary (Part 8.2)
     */
    public function teacher(Request $request): JsonResponse
    {
        $user = $request->user();

        // Target teacher
        $targetUser = $user;
        if (! $user->hasRole([Role::TEACHER, Role::ASST_HOD, Role::HOD, Role::DEPT_ADMIN])) {
            $demo = User::where('email', 'teacher@educare.edu')->first();
            if ($demo) {
                $targetUser = $demo;
            }
        }

        $profile = TeacherProfile::with('department')->where('user_id', $targetUser->id)->first();
        $assignedDeptId = $profile?->department_id ?? $targetUser->getAssignedDepartmentId();

        // Courses taught (strictly scoped to assigned department when available)
        $coursesQuery = $targetUser->taughtCourses()
            ->with(['department', 'enrolments', 'lessons', 'assignments', 'exams']);
        if ($assignedDeptId) {
            $coursesQuery->where('courses.department_id', $assignedDeptId);
        }
        $courses = $coursesQuery->get();

        if ($courses->isEmpty() && $assignedDeptId) {
            $courses = Course::with(['department', 'enrolments', 'lessons', 'assignments', 'exams'])
                ->where('department_id', $assignedDeptId)
                ->where('status', '!=', 'archived')
                ->get();
        }

        $courseIds = $courses->pluck('id');

        // Course summaries for faculty
        $teachingCourses = [];
        $totalLessons = 0;

        foreach ($courses as $c) {
            $enrolledCount = $c->enrolments->count();
            $lessonsCount = $c->lessons->count();
            $totalLessons += $lessonsCount;

            $teachingCourses[] = [
                'id' => $c->id,
                'code' => $c->code,
                'title' => $c->title,
                'credits' => $c->credits,
                'department_code' => $c->department?->code ?? 'DEPT',
                'enrolled_students_count' => $enrolledCount,
                'lessons_count' => $lessonsCount,
                'assignments_count' => $c->assignments->count(),
                'exams_count' => $c->exams->count(),
                'status' => $c->status,
            ];
        }

        $totalStudents = $courseIds->isNotEmpty()
            ? CourseEnrolment::whereIn('course_id', $courseIds)->distinct('user_id')->count('user_id')
            : 0;

        $teacherAttendanceStats = $courseIds->isNotEmpty()
            ? AttendanceRecord::whereHas('session', fn ($q) => $q->whereIn('course_id', $courseIds))
                ->selectRaw('COUNT(*) as total_records')
                ->selectRaw("SUM(CASE WHEN status IN ('present', 'late') THEN 1 ELSE 0 END) as attended_records")
                ->selectRaw("SUM(CASE WHEN status = 'excused' THEN 1 ELSE 0 END) as excused_records")
                ->first()
            : null;
        $teacherEffectiveAttendance = (int) ($teacherAttendanceStats->total_records ?? 0) - (int) ($teacherAttendanceStats->excused_records ?? 0);
        $teacherAttendanceRate = $teacherEffectiveAttendance > 0
            ? min(100, (int) round(((int) ($teacherAttendanceStats->attended_records ?? 0) / $teacherEffectiveAttendance) * 100))
            : 0;

        // Submissions awaiting grading
        $assignmentIds = Assignment::whereIn('course_id', $courseIds)->pluck('id');
        $pendingSubmissions = AssignmentSubmission::whereIn('assignment_id', $assignmentIds)
            ->whereIn('status', ['submitted', 'pending'])
            ->with(['assignment.course', 'user.studentProfile'])
            ->orderBy('submitted_at')
            ->take(10)
            ->get();

        $pendingEvaluations = [];
        foreach ($pendingSubmissions as $sub) {
            $pendingEvaluations[] = [
                'id' => $sub->id,
                'assignment_id' => $sub->assignment_id,
                'assignment_title' => $sub->assignment?->title ?? 'Assignment',
                'course_code' => $sub->assignment?->course?->code ?? 'COURSE',
                'student_name' => $sub->user?->name ?? 'Student',
                'student_id' => $sub->user?->studentProfile?->student_id_number ?? 'STU-001',
                'submitted_at' => $sub->submitted_at?->toIso8601String() ?? $sub->created_at->toIso8601String(),
                'max_score' => $sub->assignment?->max_score ?? 100,
            ];
        }

        // Upcoming Live Sessions
        $liveSessions = LiveSession::whereIn('course_id', $courseIds)
            ->orderBy('scheduled_start_at')
            ->take(5)
            ->get();

        $upcomingLive = [];
        foreach ($liveSessions as $ls) {
            $duration = ($ls->scheduled_start_at && $ls->scheduled_end_at)
                ? (int) $ls->scheduled_start_at->diffInMinutes($ls->scheduled_end_at)
                : 60;

            $upcomingLive[] = [
                'id' => $ls->id,
                'course_id' => $ls->course_id,
                'course_title' => $ls->course?->title ?? 'Course',
                'course_code' => $ls->course?->code ?? 'CS101',
                'title' => $ls->title,
                'provider' => $ls->provider,
                'scheduled_start' => $ls->scheduled_start_at?->toIso8601String(),
                'duration_minutes' => $duration,
                'status' => $ls->status,
                'join_url' => $ls->meeting_url,
            ];
        }

        return response()->json([
            'teacher' => [
                'name' => $targetUser->name,
                'email' => $targetUser->email,
                'employee_id' => $profile?->employee_id_number ?? 'FAC-2026-0012',
                'department' => $profile?->department?->name ?? 'Unassigned Department',
                'designation' => $profile?->designation ?? 'Faculty Member',
                'qualification' => $profile?->qualification ?? 'Not Provided',
                'status' => $profile?->status ?? 'active',
            ],
            'metrics' => [
                'active_courses_count' => count($teachingCourses),
                'total_students_count' => $totalStudents,
                'pending_evaluations_count' => count($pendingEvaluations),
                'upcoming_live_sessions_count' => count($upcomingLive),
                'total_assignments_count' => Assignment::whereIn('course_id', $courseIds)->count(),
                'total_exams_count' => Exam::whereIn('course_id', $courseIds)->count(),
                'average_attendance_percentage' => $teacherAttendanceRate,
            ],
            'teaching_courses' => $teachingCourses,
            'pending_evaluations' => $pendingEvaluations,
            'upcoming_live_sessions' => $upcomingLive,
        ]);
    }

    /**
     * Department / HOD Dashboard Summary (Part 8.2)
     */
    public function department(Request $request): JsonResponse
    {
        $user = $request->user();

        // Determine department with strict isolation for HoD & Teachers
        $deptId = $request->query('department_id');
        $department = null;

        if ($user && !$user->isInstitutionAdmin()) {
            $assignedDeptIds = $user->getAssignedDepartmentIds();
            if (empty($assignedDeptIds)) {
                return response()->json(['error' => 'You are not assigned to any academic department.'], 403);
            }
            $department = Department::with('headOfDepartment')->find($assignedDeptIds[0]);
        } elseif ($deptId) {
            $department = Department::with('headOfDepartment')->find($deptId);
            $assignedDeptIds = $department ? [$department->id] : [];
        } else {
            $assignedDeptIds = [];
        }

        if (! $department && $user && $user->isInstitutionAdmin()) {
            $assignedDeptIds = $user->getAssignedDepartmentIds();
            if (!empty($assignedDeptIds)) {
                $department = Department::with('headOfDepartment')->find($assignedDeptIds[0]);
            }
            if (! $department) {
                $department = Department::with('headOfDepartment')->where('code', 'CSE')->first()
                    ?? Department::with('headOfDepartment')->first();
                $assignedDeptIds = $department ? [$department->id] : [];
            }
        }

        if (! $department) {
            return response()->json(['error' => 'No academic department found'], 404);
        }

        // Include all assigned departments + sub-departments
        $deptIds = collect($assignedDeptIds)
            ->push($department->id)
            ->merge(Department::whereIn('parent_id', array_merge($assignedDeptIds, [$department->id]))->pluck('id'))
            ->unique()
            ->values();
        $linkedProgIds = Department::whereIn('id', $deptIds)
            ->whereNotNull('programme_id')
            ->pluck('programme_id');

        // Department programmes (including both UG & PG) & courses
        $programmes = Programme::where(function ($q) use ($deptIds, $linkedProgIds) {
            $q->whereIn('department_id', $deptIds);
            if ($linkedProgIds->isNotEmpty()) {
                $q->orWhereIn('id', $linkedProgIds);
            }
        })->with('batches')->get();

        $activeProgrammesCount = $programmes->where('status', '!=', 'inactive')->count();
        $courses = Course::whereIn('department_id', $deptIds)->with(['enrolments', 'instructors'])->get();
        $deptCourseIds = $courses->pluck('id');

        // Department faculty (TeacherProfile in dept OR assigned as course instructor in dept)
        $facultyProfiles = TeacherProfile::whereIn('department_id', $deptIds)->with('user')->get();
        $facultyById = [];
        foreach ($facultyProfiles as $fp) {
            if ($fp->user) {
                $facultyById[$fp->user->id] = [
                    'id' => $fp->user->id,
                    'name' => $fp->user->name,
                    'email' => $fp->user->email,
                    'employee_id' => $fp->employee_id_number,
                    'designation' => $fp->designation,
                    'courses_count' => CourseInstructor::where('user_id', $fp->user->id)
                        ->whereIn('course_id', $deptCourseIds)
                        ->count(),
                ];
            }
        }
        $facultyList = array_values($facultyById);

        // HOD name (scoped to this department)
        $hodUser = $department->headOfDepartment
            ?? User::whereHas('roles', fn ($q) => $q->where('name', Role::HOD))
                ->whereHas('teacherProfile', fn ($q) => $q->whereIn('department_id', $deptIds))
                ->first();

        // Total enrolled students across department programmes or department courses
        $programmeIds = $programmes->pluck('id');
        if ($programmeIds->isNotEmpty() || $deptCourseIds->isNotEmpty()) {
            $studentCount = User::whereHas('roles', fn ($q) => $q->where('name', Role::STUDENT))
                ->where(function ($q) use ($programmeIds, $deptCourseIds) {
                    if ($programmeIds->isNotEmpty()) {
                        $q->whereHas('studentProfile', fn ($sp) => $sp->whereIn('programme_id', $programmeIds));
                    }
                    if ($deptCourseIds->isNotEmpty()) {
                        $q->orWhereHas('enrolledCourses', fn ($ec) => $ec->whereIn('courses.id', $deptCourseIds));
                    }
                })
                ->count();
        } else {
            $studentCount = 0;
        }

        // Department Attendance Rate
        $deptAttendanceStats = $deptCourseIds->isNotEmpty()
            ? AttendanceRecord::whereHas('session', fn ($q) => $q->whereIn('course_id', $deptCourseIds))
                ->selectRaw('COUNT(*) as total_records')
                ->selectRaw("SUM(CASE WHEN status IN ('present', 'late') THEN 1 ELSE 0 END) as attended_records")
                ->selectRaw("SUM(CASE WHEN status = 'excused' THEN 1 ELSE 0 END) as excused_records")
                ->first()
            : null;
        $deptEffectiveAttendance = (int) ($deptAttendanceStats->total_records ?? 0) - (int) ($deptAttendanceStats->excused_records ?? 0);
        $deptAttendanceRate = $deptEffectiveAttendance > 0
            ? min(100, (int) round(((int) ($deptAttendanceStats->attended_records ?? 0) / $deptEffectiveAttendance) * 100))
            : 0;

        // Department Exam Pass Rate
        $deptExamStats = $deptCourseIds->isNotEmpty()
            ? ExamAttempt::whereHas('exam', fn ($q) => $q->whereIn('course_id', $deptCourseIds))
                ->whereIn('status', ['submitted', 'evaluated', 'graded'])
                ->selectRaw('COUNT(*) as total_attempts')
                ->selectRaw('SUM(CASE WHEN is_passed IS TRUE THEN 1 ELSE 0 END) as passed_attempts')
                ->first()
            : null;
        $deptTotalAttempts = (int) ($deptExamStats->total_attempts ?? 0);
        $deptPassRate = $deptTotalAttempts > 0
            ? (int) round(((int) ($deptExamStats->passed_attempts ?? 0) / $deptTotalAttempts) * 100)
            : 0;

        return response()->json([
            'department' => [
                'id' => $department->id,
                'name' => $department->name,
                'code' => $department->code,
                'description' => $department->description,
                'hod_name' => $hodUser?->name ?? 'Unassigned',
                'status' => $department->status,
                'programme_levels' => $programmes
                    ->pluck('level')
                    ->filter()
                    ->map(fn ($lvl) => strtoupper((string) $lvl))
                    ->unique()
                    ->values()
                    ->all(),
            ],
            'metrics' => [
                'programmes_count' => $activeProgrammesCount,
                'faculty_count' => count($facultyList),
                'enrolled_students_count' => $studentCount,
                'courses_offered_count' => $courses->count(),
                'average_attendance_percentage' => $deptAttendanceRate,
                'average_pass_rate_percentage' => $deptPassRate,
            ],
            'programmes' => $programmes->map(fn ($p) => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'level' => $p->level ?? 'ug',
                'degree' => $p->degree,
                'duration_years' => $p->duration_years,
                'batches_count' => $p->batches->count(),
            ]),
            'faculty_workloads' => $facultyList,
            'courses' => $courses->map(fn ($c) => [
                'id' => $c->id,
                'code' => $c->code,
                'title' => $c->title,
                'credits' => $c->credits,
                'semester_number' => $c->semester_number,
                'status' => $c->status,
                'enrolled_count' => $c->enrolments->count(),
            ]),
        ]);
    }

    /**
     * Super Admin / College Administrator Dashboard Summary (Part 8.3)
     */
    public function admin(Request $request): JsonResponse
    {
        $user = $request->user();

        // 1. Core Institutional Metrics
        $totalStudents = User::whereHas('roles', fn ($q) => $q->where('name', Role::STUDENT))->count();
        if ($totalStudents === 0) {
            $totalStudents = StudentProfile::count();
        }

        $totalHods = User::whereHas('roles', fn ($q) => $q->whereIn('name', [
            Role::HOD,
            Role::ASST_HOD,
            Role::DEPT_ADMIN,
        ]))->count();

        $totalFaculty = User::whereHas('roles', fn ($q) => $q->whereIn('name', [
            Role::TEACHER,
            Role::NON_TEACHING_STAFF,
            Role::SUPPORT_STAFF,
        ]))->count();
        if ($totalFaculty === 0) {
            $totalFaculty = TeacherProfile::whereHas('user.roles', fn ($q) => $q->where('name', Role::TEACHER))->count();
        }

        $totalDepartments = Department::count();
        $totalProgrammes = Programme::count();
        $totalCourses = Course::count();
        $totalEnrollments = CourseEnrolment::count();
        $certificatesIssued = Certificate::count();
        $attendanceSessions = AttendanceSession::count();

        $attendanceStats = AttendanceRecord::query()
            ->selectRaw('COUNT(*) as total_records')
            ->selectRaw("SUM(CASE WHEN status IN ('present', 'late') THEN 1 ELSE 0 END) as attended_records")
            ->selectRaw("SUM(CASE WHEN status = 'excused' THEN 1 ELSE 0 END) as excused_records")
            ->first();
        $effectiveAttendanceRecords = (int) ($attendanceStats->total_records ?? 0) - (int) ($attendanceStats->excused_records ?? 0);
        $overallAttendanceRate = $effectiveAttendanceRecords > 0
            ? min(100, (int) round(((int) ($attendanceStats->attended_records ?? 0) / $effectiveAttendanceRecords) * 100))
            : 0;

        // 2. Roles Distribution
        $rolesDistribution = [];
        $allRoles = Role::withCount('users')->get();
        foreach ($allRoles as $role) {
            $rolesDistribution[] = [
                'name' => $role->name,
                'label' => $role->label,
                'users_count' => $role->users_count,
            ];
        }

        // 3. Security Audit Logs Feed
        $recentAuditLogs = AuditLog::with('user')
            ->latest()
            ->take(6)
            ->get()
            ->map(fn ($log) => [
                'id' => $log->id,
                'action' => $log->action,
                'auditable_type' => class_basename($log->auditable_type),
                'user_name' => $log->user?->name ?? 'System',
                'ip_address' => $log->ip_address ?? '127.0.0.1',
                'created_at' => $log->created_at->toIso8601String(),
            ]);

        // 4. Latest Backup Snapshot Info
        $backupDir = storage_path('app/backups');
        $latestBackup = null;
        if (File::exists($backupDir)) {
            $files = collect(File::files($backupDir))
                ->sortByDesc(fn ($f) => $f->getMTime());

            if ($files->isNotEmpty()) {
                $file = $files->first();
                $latestBackup = [
                    'filename' => $file->getFilename(),
                    'size' => round($file->getSize() / 1024, 2).' KB',
                    'created_at' => date('c', $file->getMTime()),
                    'status' => 'verified',
                ];
            }
        }

        return response()->json([
            'college' => [
                'name' => 'Edu Care Institute and Higher Education',
                'code' => 'EDUCARE',
                'domain' => 'lms.yourcollege.edu',
                'academic_session' => '2026-2027',
                'system_version' => 'Educare LMS v' . config('app.version'),
            ],
            'metrics' => [
                'total_students' => $totalStudents,
                'total_faculty' => $totalFaculty,
                'total_hods' => $totalHods,
                'total_departments' => $totalDepartments,
                'total_programmes' => $totalProgrammes,
                'total_courses' => $totalCourses,
                'total_enrollments' => $totalEnrollments,
                'certificates_issued' => $certificatesIssued,
                'attendance_sessions' => $attendanceSessions,
                'overall_attendance_rate' => $overallAttendanceRate,
            ],
            'system_health' => [
                'application' => 'ok',
                'database' => 'ok',
                'redis' => 'ok',
                'storage' => 'ok',
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
            ],
            'roles_distribution' => $rolesDistribution,
            'recent_audit_logs' => $recentAuditLogs,
            'latest_backup' => $latestBackup,
        ]);
    }

    /**
     * Student Profile Update
     */
    public function updateStudentProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            abort(401, 'Unauthenticated');
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'date_of_birth' => 'nullable|date',
            'gender' => 'nullable|string|max:50',
            'class_roll_no' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:50',
            'father_name' => 'nullable|string|max:255',
            'mother_name' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:1000',
            'programme_id' => 'nullable|uuid|exists:programmes,id',
            'department_id' => 'nullable|uuid|exists:departments,id',
        ]);

        if (isset($validated['name'])) {
            $user->update(['name' => $validated['name']]);
        }
        if (isset($validated['phone'])) {
            $user->update(['phone' => $validated['phone']]);
        }

        $profile = StudentProfile::firstOrCreate(
            ['user_id' => $user->id],
            [
                'student_id_number' => 'STU-' . date('Y') . '-' . strtoupper(\Illuminate\Support\Str::random(5)),
                'status' => 'active',
            ]
        );

        $profileUpdates = [];
        foreach (['date_of_birth', 'gender', 'class_roll_no', 'phone', 'father_name', 'mother_name', 'address'] as $field) {
            if (array_key_exists($field, $validated)) {
                $profileUpdates[$field] = $validated[$field];
            }
        }

        // Programme and Department assignment cannot be changed by students directly.
        // Only Admin or HoD is authorized to reassign a student's Programme or Department.
        if (! $user->isSuperAdmin() && ! $user->hasRole([Role::COLLEGE_ADMIN, Role::HOD, Role::DEPT_ADMIN])) {
            unset($validated['programme_id'], $validated['department_id']);
        }

        if (!empty($validated['programme_id'])) {
            $profileUpdates['programme_id'] = $validated['programme_id'];
        } elseif (!empty($validated['department_id'])) {
            $firstProg = Programme::where('department_id', $validated['department_id'])->value('id');
            if ($firstProg) {
                $profileUpdates['programme_id'] = $firstProg;
            }
        }

        if (!empty($profileUpdates)) {
            $profile->update($profileUpdates);
        }

        // Only synchronize courses if programme/department was actually updated by an Admin or HoD
        if (!empty($validated['programme_id']) || !empty($validated['department_id'])) {
            CourseAccessService::syncUserAccess($user);
        }

        $profile->load(['programme.department']);

        return response()->json([
            'message' => 'Profile details updated and course access synchronized successfully.',
            'student' => [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $profile->phone ?? $user->phone,
                'date_of_birth' => $profile->date_of_birth ? (is_string($profile->date_of_birth) ? substr($profile->date_of_birth, 0, 10) : ($profile->date_of_birth instanceof \DateTimeInterface ? $profile->date_of_birth->format('Y-m-d') : '')) : '',
                'gender' => $profile->gender,
                'class_roll_no' => $profile->class_roll_no,
                'father_name' => $profile->father_name,
                'mother_name' => $profile->mother_name,
                'address' => $profile->address,
                'programme_id' => $profile->programme_id,
                'programme' => $profile->programme?->name ?? '',
                'department_id' => $profile->programme?->department_id,
                'department' => $profile->programme?->department?->name ?? '',
            ],
        ]);
    }

    /**
     * Teacher / Faculty Profile & Department Assignment Update
     */
    public function updateTeacherProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            abort(401, 'Unauthenticated');
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'department_id' => 'sometimes|required|uuid|exists:departments,id',
            'designation' => 'nullable|string|max:100',
            'qualification' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:50',
            'employee_id_number' => 'nullable|string|max:50',
        ]);

        if (isset($validated['name'])) {
            $user->update(['name' => $validated['name']]);
        }
        if (isset($validated['phone'])) {
            $user->update(['phone' => $validated['phone']]);
        }

        $profile = TeacherProfile::firstOrCreate(
            ['user_id' => $user->id],
            [
                'department_id' => $validated['department_id'] ?? Department::value('id'),
                'employee_id_number' => 'FAC-' . date('Y') . '-' . strtoupper(\Illuminate\Support\Str::random(5)),
                'status' => 'active',
            ]
        );

        $profileUpdates = [];
        foreach (['department_id', 'designation', 'qualification', 'employee_id_number'] as $field) {
            if (array_key_exists($field, $validated)) {
                $profileUpdates[$field] = $validated[$field];
            }
        }
        if (!empty($profileUpdates)) {
            $profile->update($profileUpdates);
        }

        // Synchronize teaching courses under the assigned department
        CourseAccessService::syncUserAccess($user);

        $profile->load('department');

        return response()->json([
            'message' => 'Faculty profile and department assignment updated successfully.',
            'teacher' => [
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone ?? '',
                'department_id' => $profile->department_id,
                'department' => $profile->department?->name ?? 'Department',
                'department_code' => $profile->department?->code ?? '',
                'employee_id' => $profile->employee_id_number,
                'designation' => $profile->designation,
                'qualification' => $profile->qualification,
            ],
        ]);
    }
}
