<?php

namespace App\Services;

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseEnrolment;
use App\Models\CourseInstructor;
use App\Models\Department;
use App\Models\Programme;
use App\Models\Role;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use App\Models\User;

class CourseAccessService
{
    private static function getOrCreateActiveSession(): AcademicSession
    {
        $activeSession = AcademicSession::where('is_current', true)->first()
            ?? AcademicSession::latest()->first();

        if (! $activeSession) {
            $activeSession = AcademicSession::firstOrCreate(
                ['name' => '2026-2027'],
                [
                    'start_date' => '2026-08-01',
                    'end_date' => '2027-05-31',
                    'is_current' => true,
                    'status' => 'active',
                ]
            );
        }

        return $activeSession;
    }

    /**
     * Synchronizes all course enrolments and instructor assignments for a user
     * based on their assigned Department and Programme.
     */
    public static function syncUserAccess(User $user): void
    {
        $activeSession = self::getOrCreateActiveSession();

        // 1. STUDENT SYNCHRONIZATION
        if ($user->hasRole(Role::STUDENT) || $user->studentProfile()->exists()) {
            $studentProfile = $user->studentProfile;
            if ($studentProfile && $studentProfile->programme_id) {
                $programme = Programme::with('departments')->find($studentProfile->programme_id);
                if ($programme) {
                    $deptIds = collect([$programme->department_id])
                        ->merge($programme->departments->pluck('id'))
                        ->filter()
                        ->unique()
                        ->values();

                    // All published courses under this programme OR general department courses
                    $courses = Course::where(function ($q) use ($programme, $deptIds) {
                        $q->where('programme_id', $programme->id);
                        if ($deptIds->isNotEmpty()) {
                            $q->orWhere(function ($sub) use ($deptIds) {
                                $sub->whereIn('department_id', $deptIds)
                                    ->whereNull('programme_id');
                            });
                        }
                    })
                    ->where('status', 'published')
                    ->get();

                    foreach ($courses as $course) {
                        CourseEnrolment::firstOrCreate([
                            'course_id' => $course->id,
                            'user_id' => $user->id,
                            'academic_session_id' => $activeSession->id,
                        ], [
                            'status' => 'enrolled',
                            'enrolled_at' => now(),
                        ]);
                    }

                    // Remove enrolment from other departments/programmes if student was transferred
                    if ($deptIds->isNotEmpty()) {
                        CourseEnrolment::where('user_id', $user->id)
                            ->whereHas('course', function ($q) use ($deptIds, $programme) {
                                $q->where(function ($inner) use ($deptIds, $programme) {
                                    $inner->whereNotIn('department_id', $deptIds)
                                        ->where(function ($p) use ($programme) {
                                            $p->whereNull('programme_id')
                                                ->orWhere('programme_id', '!=', $programme->id);
                                        });
                                });
                            })
                            ->delete();
                    }
                }
            }
        }

        // 2. TEACHER / HOD SYNCHRONIZATION
        if (
            !$user->hasRole([Role::SUPER_ADMIN, Role::COLLEGE_ADMIN, Role::PRINCIPAL])
            && $user->hasRole([Role::TEACHER, Role::ASST_HOD, Role::HOD, Role::DEPT_ADMIN])
        ) {
            $teacherProfile = $user->teacherProfile;
            $deptId = $teacherProfile?->department_id ?? $user->getAssignedDepartmentId();

            if ($deptId) {
                // If HoD, update department's head_of_department_id
                if ($user->hasRole([Role::HOD, Role::DEPT_ADMIN])) {
                    Department::where('id', $deptId)->update(['head_of_department_id' => $user->id]);
                }

                // Assign teacher/HoD to all non-archived courses in this department
                $courses = Course::where('department_id', $deptId)
                    ->where('status', '!=', 'archived')
                    ->get();

                $instructorRole = $user->hasRole([Role::HOD, Role::DEPT_ADMIN])
                    ? 'admin'
                    : ($user->hasRole(Role::ASST_HOD) ? 'instructor' : 'lead');

                foreach ($courses as $course) {
                    CourseInstructor::updateOrCreate([
                        'course_id' => $course->id,
                        'user_id' => $user->id,
                        'academic_session_id' => $activeSession->id,
                    ], [
                        'role' => $instructorRole,
                    ]);
                }

                // If teacher changed department, remove them from previous department courses
                CourseInstructor::where('user_id', $user->id)
                    ->whereHas('course', function ($q) use ($deptId) {
                        $q->where('department_id', '!=', $deptId);
                    })
                    ->delete();
            }
        }
    }

    /**
     * Automatically enrols eligible students and assigns department faculty/HoD
     * when a course (or its lesson) is created or published.
     */
    public static function syncCourseAccess(Course $course): void
    {
        if ($course->status === 'archived') {
            return;
        }

        $activeSession = self::getOrCreateActiveSession();

        // 1. Assign all Faculty & HoD of the course's department
        if ($course->department_id) {
            $teacherUserIds = TeacherProfile::where('department_id', $course->department_id)
                ->pluck('user_id');
            $hodUserIds = Department::where('id', $course->department_id)
                ->whereNotNull('head_of_department_id')
                ->pluck('head_of_department_id');

            $staffIds = $teacherUserIds->merge($hodUserIds)->filter()->unique();
            if ($staffIds->isNotEmpty()) {
                $staffUsers = User::with('roles')->whereIn('id', $staffIds)->get();
                foreach ($staffUsers as $staff) {
                    if ($staff->hasRole([Role::SUPER_ADMIN, Role::COLLEGE_ADMIN, Role::PRINCIPAL])) {
                        continue;
                    }
                    if (!$staff->hasRole([Role::HOD, Role::DEPT_ADMIN, Role::ASST_HOD, Role::TEACHER])) {
                        continue;
                    }
                    $instructorRole = $staff->hasRole([Role::HOD, Role::DEPT_ADMIN])
                        ? 'admin'
                        : ($staff->hasRole(Role::ASST_HOD) ? 'instructor' : 'lead');
                    CourseInstructor::updateOrCreate([
                        'course_id' => $course->id,
                        'user_id' => $staff->id,
                        'academic_session_id' => $activeSession->id,
                    ], [
                        'role' => $instructorRole,
                    ]);
                }
            }
        }

        // 2. Auto-enrol students when the course is published
        if ($course->status === 'published') {
            $programmeIds = collect();
            if ($course->programme_id) {
                $programmeIds->push($course->programme_id);
            } elseif ($course->department_id) {
                $programmeIds = Programme::where('department_id', $course->department_id)->pluck('id');
                $linkedProgId = Department::where('id', $course->department_id)->value('programme_id');
                if ($linkedProgId) {
                    $programmeIds->push($linkedProgId);
                }
            }

            $programmeIds = $programmeIds->filter()->unique()->values();
            if ($programmeIds->isNotEmpty()) {
                $studentUserIds = StudentProfile::whereIn('programme_id', $programmeIds)
                    ->pluck('user_id')
                    ->filter()
                    ->unique();

                foreach ($studentUserIds as $studentUserId) {
                    CourseEnrolment::firstOrCreate([
                        'course_id' => $course->id,
                        'user_id' => $studentUserId,
                        'academic_session_id' => $activeSession->id,
                    ], [
                        'status' => 'enrolled',
                        'enrolled_at' => now(),
                    ]);
                }
            }
        }
    }
}
