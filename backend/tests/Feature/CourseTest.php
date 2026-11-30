<?php

namespace Tests\Feature;

use App\Models\AcademicSession;
use App\Models\Course;
use App\Models\CourseEnrolment;
use App\Models\Department;
use App\Models\Programme;
use App\Models\Role;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Services\CourseAttachmentAccessService;
use Database\Seeders\AcademicSeeder;
use Database\Seeders\CourseSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CourseTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private string $adminToken;
    private User $teacher;
    private string $teacherToken;
    private User $student;
    private string $studentToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(AcademicSeeder::class);
        $this->seed(CourseSeeder::class);

        $this->admin = User::where('email', 'admin@educare.edu')->first();
        $this->adminToken = $this->admin->createToken('admin-token')->plainTextToken;

        // Teacher
        $teacherRole = Role::where('name', Role::TEACHER)->first();
        $this->teacher = User::create([
            'name' => 'Prof. Alan Turing',
            'email' => 'turing@faculty.educare.edu',
            'password' => Hash::make('Teacher123!'),
            'status' => 'active',
        ]);
        $this->teacher->roles()->attach($teacherRole->id);
        $this->teacherToken = $this->teacher->createToken('teacher-token')->plainTextToken;

        // Student
        $studentRole = Role::where('name', Role::STUDENT)->first();
        $this->student = User::create([
            'name' => 'Grace Hopper',
            'email' => 'grace@student.educare.edu',
            'password' => Hash::make('Student123!'),
            'status' => 'active',
        ]);
        $this->student->roles()->attach($studentRole->id);
        $this->studentToken = $this->student->createToken('student-token')->plainTextToken;
    }

    public function test_authenticated_user_can_list_published_courses(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->studentToken)
            ->getJson('/api/v1/courses');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'courses' => [
                    '*' => [
                        'id',
                        'code',
                        'title',
                        'credits',
                        'level',
                        'status',
                        'department',
                    ],
                ],
            ]);

        $this->assertGreaterThanOrEqual(2, count($response->json('courses')));
    }

    public function test_teacher_can_create_course(): void
    {
        $cse = Department::where('code', 'CSE')->first();

        $response = $this->withHeader('Authorization', 'Bearer '.$this->teacherToken)
            ->postJson('/api/v1/courses', [
                'department_id' => $cse->id,
                'code' => 'CS301',
                'title' => 'Operating Systems',
                'description' => 'Processes, concurrency, virtual memory, file systems.',
                'credits' => 4,
                'level' => 'Undergraduate',
                'status' => 'published',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('course.code', 'CS301')
            ->assertJsonPath('course.title', 'Operating Systems');

        $this->assertDatabaseHas('courses', ['code' => 'CS301']);
    }

    public function test_course_video_urls_remain_external_without_bypassing_private_key_checks(): void
    {
        $department = Department::where('code', 'CSE')->firstOrFail();
        $externalUrl = 'https://media.example.test/course-intro.mp4';

        $response = $this->withHeader('Authorization', 'Bearer '.$this->teacherToken)
            ->postJson('/api/v1/courses', [
                'department_id' => $department->id,
                'code' => 'CS302',
                'title' => 'External Video Course',
                'credits' => 3,
                'status' => 'published',
                'video_url' => $externalUrl,
            ])
            ->assertCreated();

        $lesson = \App\Models\Lesson::where('course_id', $response->json('course.id'))->firstOrFail();
        $this->assertSame($externalUrl, $lesson->video_url);
        $this->assertNull($lesson->attachment_path);
        $this->assertFalse(app(CourseAttachmentAccessService::class)->canAttach($this->teacher, $externalUrl));
    }

    public function test_course_creation_validates_department_and_unique_code(): void
    {
        $cse = Department::where('code', 'CSE')->first();

        $response = $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->postJson('/api/v1/courses', [
                'department_id' => $cse->id,
                'code' => 'CS101', // Already seeded
                'title' => 'Duplicate Data Structures',
                'credits' => 3,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['code']);
    }

    public function test_admin_can_update_course(): void
    {
        $course = Course::where('code', 'CS101')->first();

        $response = $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->putJson('/api/v1/courses/'.$course->id, [
                'department_id' => $course->department_id,
                'code' => 'CS101',
                'title' => 'Data Structures and Algorithms (Honours)',
                'credits' => 4,
                'status' => 'published',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('course.title', 'Data Structures and Algorithms (Honours)');
    }

    public function test_course_material_download_requires_enrolment_or_management_access(): void
    {
        config(['lms.attachments_disk' => 'local']);
        \Illuminate\Support\Facades\Storage::fake('local');
        \Illuminate\Support\Facades\Storage::fake('public');
        $course = Course::where('code', 'CS101')->firstOrFail();
        $path = 'lesson-materials/private-material.pdf';
        $htmlPath = 'lesson-materials/legacy-material.html';
        $svgPath = '/storage/lesson-materials/legacy-material.svg';
        \Illuminate\Support\Facades\Storage::disk('local')->put($path, 'private course material');
        \Illuminate\Support\Facades\Storage::disk('local')->put($htmlPath, '<script>active content</script>');
        \Illuminate\Support\Facades\Storage::disk('public')->put(
            'lesson-materials/legacy-material.svg',
            '<svg xmlns="http://www.w3.org/2000/svg"></svg>'
        );
        $course->update([
            'materials' => [[
                'title' => 'Private material',
                'type' => 'pdf',
                'url' => $path,
            ], [
                'title' => 'Legacy HTML',
                'type' => 'pdf',
                'url' => $htmlPath,
            ], [
                'title' => 'Legacy SVG',
                'type' => 'image',
                'url' => $svgPath,
            ]],
        ]);

        $this->getJson('/api/v1/courses/'.$course->id.'/attachment?path='.urlencode($svgPath))
            ->assertUnauthorized();

        $this->withHeader('Authorization', 'Bearer '.$this->studentToken)
            ->getJson('/api/v1/courses/'.$course->id)
            ->assertOk();

        $this->withHeader('Authorization', 'Bearer '.$this->studentToken)
            ->get('/api/v1/courses/'.$course->id.'/attachment?path='.urlencode($path))
            ->assertForbidden();

        CourseEnrolment::create([
            'course_id' => $course->id,
            'user_id' => $this->student->id,
            'academic_session_id' => AcademicSession::where('is_current', true)->value('id'),
            'status' => 'enrolled',
        ]);

        $this->withHeader('Authorization', 'Bearer '.$this->studentToken)
            ->get('/api/v1/courses/'.$course->id.'/attachment?path='.urlencode($path))
            ->assertOk();

        foreach ([$htmlPath, $svgPath] as $activePath) {
            $response = $this->withHeader('Authorization', 'Bearer '.$this->studentToken)
                ->get('/api/v1/courses/'.$course->id.'/attachment?path='.urlencode($activePath));

            $response->assertOk()
                ->assertHeader('Content-Type', 'application/octet-stream');
            $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        }
    }

    public function test_teacher_cannot_attach_material_owned_by_an_inaccessible_course(): void
    {
        $ownerCourse = Course::where('code', 'CS101')->firstOrFail();
        $privatePath = 'lesson-materials/'.$this->admin->id.'/restricted.pdf';
        $ownerCourse->update([
            'materials' => [[
                'title' => 'Restricted material',
                'type' => 'pdf',
                'url' => $privatePath,
            ]],
        ]);

        $this->withHeader('Authorization', 'Bearer '.$this->teacherToken)
            ->postJson('/api/v1/courses', [
                'department_id' => $ownerCourse->department_id,
                'code' => 'CS398',
                'title' => 'Unauthorized material reuse',
                'credits' => 3,
                'status' => 'published',
                'materials' => [[
                    'title' => 'Restricted material',
                    'type' => 'pdf',
                    'url' => $privatePath,
                ]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['materials.0.url']);
    }

    public function test_uploaded_course_video_is_streamed_through_authorized_lesson_route(): void
    {
        config(['lms.attachments_disk' => 'local']);
        \Illuminate\Support\Facades\Storage::fake('local');
        $upload = $this->withHeader('Authorization', 'Bearer '.$this->teacherToken)
            ->post('/api/v1/lessons/upload-attachment', [
                'file' => \Illuminate\Http\UploadedFile::fake()->create('intro.mp4', 100, 'video/mp4'),
            ])
            ->assertCreated();
        $path = $upload->json('attachment_path');

        $courseResponse = $this->withHeader('Authorization', 'Bearer '.$this->teacherToken)
            ->postJson('/api/v1/courses', [
                'department_id' => Department::where('code', 'CSE')->value('id'),
                'code' => 'CS399',
                'title' => 'Uploaded video course',
                'credits' => 3,
                'status' => 'published',
                'materials' => [[
                    'title' => 'Introduction',
                    'type' => 'video',
                    'url' => $path,
                ]],
            ])
            ->assertCreated();
        $courseId = $courseResponse->json('course.id');
        $lesson = \App\Models\Lesson::where('course_id', $courseId)->firstOrFail();

        $this->assertSame($path, $lesson->attachment_path);
        $this->assertNull($lesson->video_url);

        $access = $this->withHeader('Authorization', 'Bearer '.$this->teacherToken)
            ->getJson('/api/v1/lessons/'.$lesson->id.'/access')
            ->assertOk();

        $this->assertSame('/api/v1/lessons/'.$lesson->id.'/attachment?source=video', $access->json('stream_url'));
        $this->withHeader('Authorization', 'Bearer '.$this->teacherToken)
            ->get('/api/v1/lessons/'.$lesson->id.'/attachment')
            ->assertOk();
    }

    public function test_department_administrator_cannot_unenroll_across_departments(): void
    {
        $course = Course::where('code', 'CS101')->firstOrFail();
        $otherDepartment = Department::create([
            'name' => 'Other Department',
            'code' => 'OTHER',
        ]);
        $otherCourse = Course::create([
            'department_id' => $otherDepartment->id,
            'code' => 'OT101',
            'title' => 'Other Department Course',
            'credits' => 3,
            'status' => 'published',
        ]);
        $departmentAdmin = User::factory()->create();
        $departmentAdmin->roles()->attach(Role::where('name', Role::DEPT_ADMIN)->value('id'));
        TeacherProfile::create([
            'user_id' => $departmentAdmin->id,
            'department_id' => $course->department_id,
            'employee_id_number' => 'FAC-DEPT-1',
            'designation' => 'Department Administrator',
            'status' => 'active',
        ]);
        $enrolment = CourseEnrolment::create([
            'course_id' => $otherCourse->id,
            'user_id' => $this->student->id,
            'academic_session_id' => AcademicSession::where('is_current', true)->value('id'),
            'status' => 'enrolled',
        ]);

        $this->actingAs($departmentAdmin, 'sanctum')
            ->deleteJson('/api/v1/courses/'.$otherCourse->id.'/enrolments/'.$this->student->id)
            ->assertForbidden();

        $this->assertDatabaseHas('course_enrolments', ['id' => $enrolment->id]);
    }

    public function test_admin_can_assign_and_remove_instructor(): void
    {
        $course = Course::where('code', 'CS101')->first();

        // Assign teacher
        $assignResponse = $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->postJson('/api/v1/courses/'.$course->id.'/instructors', [
                'user_id' => $this->teacher->id,
                'role' => 'assistant',
            ]);

        $assignResponse->assertStatus(200)
            ->assertJsonPath('instructor.role', 'assistant');

        $this->assertDatabaseHas('course_instructors', [
            'course_id' => $course->id,
            'user_id' => $this->teacher->id,
            'role' => 'assistant',
        ]);

        // Remove instructor
        $removeResponse = $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->deleteJson('/api/v1/courses/'.$course->id.'/instructors/'.$this->teacher->id);

        $removeResponse->assertStatus(200);

        $this->assertDatabaseMissing('course_instructors', [
            'course_id' => $course->id,
            'user_id' => $this->teacher->id,
        ]);
    }

    public function test_student_can_enroll_in_published_course(): void
    {
        $course = Course::where('code', 'CS101')->first();
        $session = AcademicSession::where('is_current', true)->first();

        $response = $this->withHeader('Authorization', 'Bearer '.$this->studentToken)
            ->postJson('/api/v1/courses/'.$course->id.'/enroll', [
                'academic_session_id' => $session->id,
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('enrolment.status', 'enrolled')
            ->assertJsonPath('enrolment.course_id', $course->id);

        $this->assertDatabaseHas('course_enrolments', [
            'course_id' => $course->id,
            'user_id' => $this->student->id,
        ]);
    }

    public function test_duplicate_enrolment_in_same_session_is_handled(): void
    {
        $course = Course::where('code', 'CS101')->first();
        $session = AcademicSession::where('is_current', true)->first();

        // First enrolment
        $this->withHeader('Authorization', 'Bearer '.$this->studentToken)
            ->postJson('/api/v1/courses/'.$course->id.'/enroll', [
                'academic_session_id' => $session->id,
            ])->assertStatus(201);

        // Second duplicate enrolment
        $response = $this->withHeader('Authorization', 'Bearer '.$this->studentToken)
            ->postJson('/api/v1/courses/'.$course->id.'/enroll', [
                'academic_session_id' => $session->id,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('message', 'User is already enrolled in this course for the selected session.');
    }

    public function test_student_cannot_create_course(): void
    {
        $cse = Department::where('code', 'CSE')->first();

        $response = $this->withHeader('Authorization', 'Bearer '.$this->studentToken)
            ->postJson('/api/v1/courses', [
                'department_id' => $cse->id,
                'code' => 'CS999',
                'title' => 'Unauthorized Course',
                'credits' => 3,
            ]);

        $response->assertStatus(403);
    }

    public function test_student_cannot_view_enrolments_or_unenroll_another_student(): void
    {
        $course = Course::where('code', 'CS101')->first();
        $session = AcademicSession::where('is_current', true)->first();

        $otherStudentRole = Role::where('name', Role::STUDENT)->first();
        $otherStudent = User::create([
            'name' => 'Ada Lovelace',
            'email' => 'ada@student.educare.edu',
            'password' => Hash::make('Student123!'),
            'status' => 'active',
        ]);
        $otherStudent->roles()->attach($otherStudentRole->id);
        $otherToken = $otherStudent->createToken('other-student')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$this->studentToken)
            ->postJson('/api/v1/courses/'.$course->id.'/enroll', [
                'academic_session_id' => $session->id,
            ])->assertStatus(201);

        $this->app['auth']->forgetGuards();

        // Another student cannot list enrolments or unenroll the enrolled student
        $this->withHeader('Authorization', 'Bearer '.$otherToken)
            ->getJson('/api/v1/courses/'.$course->id.'/enrolments')
            ->assertStatus(403);

        $this->withHeader('Authorization', 'Bearer '.$otherToken)
            ->deleteJson('/api/v1/courses/'.$course->id.'/enrolments/'.$this->student->id)
            ->assertStatus(403);

        $this->assertDatabaseHas('course_enrolments', [
            'course_id' => $course->id,
            'user_id' => $this->student->id,
        ]);

        $this->app['auth']->forgetGuards();

        // Student cannot self-unenroll (only admin/School admin can unenroll)
        $this->withHeader('Authorization', 'Bearer '.$this->studentToken)
            ->deleteJson('/api/v1/courses/'.$course->id.'/enrolments/'.$this->student->id)
            ->assertStatus(403);

        $this->assertDatabaseHas('course_enrolments', [
            'course_id' => $course->id,
            'user_id' => $this->student->id,
        ]);
    }

    public function test_admin_can_unenroll_student(): void
    {
        $course = Course::where('code', 'CS101')->first();
        $session = AcademicSession::where('is_current', true)->first();

        $this->withHeader('Authorization', 'Bearer '.$this->studentToken)
            ->postJson('/api/v1/courses/'.$course->id.'/enroll', [
                'academic_session_id' => $session->id,
            ])->assertStatus(201);

        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->deleteJson('/api/v1/courses/'.$course->id.'/enrolments/'.$this->student->id)
            ->assertStatus(200);

        $this->assertDatabaseMissing('course_enrolments', [
            'course_id' => $course->id,
            'user_id' => $this->student->id,
        ]);
    }
}
