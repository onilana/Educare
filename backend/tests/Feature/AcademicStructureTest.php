<?php

namespace Tests\Feature;

use App\Models\AcademicSession;
use App\Models\Department;
use App\Models\Programme;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\AcademicSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AcademicStructureTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private string $adminToken;
    private User $student;
    private string $studentToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(AcademicSeeder::class);

        $this->admin = User::where('email', 'admin@educare.edu')->first();
        $this->adminToken = $this->admin->createToken('admin-token')->plainTextToken;

        $studentRole = Role::where('name', Role::STUDENT)->first();
        $this->student = User::create([
            'name' => 'John Student',
            'email' => 'john@student.educare.edu',
            'password' => Hash::make('Secret123!'),
            'status' => 'active',
        ]);
        $this->student->roles()->attach($studentRole->id);
        $this->studentToken = $this->student->createToken('student-token')->plainTextToken;
    }

    public function test_unassigned_user_cannot_list_unassigned_departments(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->studentToken)
            ->getJson('/api/v1/academic/departments');

        $response->assertStatus(200)
            ->assertExactJson(['departments' => []]);
    }

    public function test_super_admin_can_list_all_departments(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->getJson('/api/v1/academic/departments');

        $response->assertStatus(200);
        $this->assertCount(Department::count(), $response->json('departments'));
    }

    public function test_hod_lists_only_assigned_departments_and_programmes(): void
    {
        $hod = User::create([
            'name' => 'Assigned HOD',
            'email' => 'assigned.hod@educare.edu',
            'password' => Hash::make('Secret123!'),
            'status' => 'active',
        ]);
        $hod->roles()->attach(Role::where('name', Role::HOD)->value('id'));

        $firstDepartment = Department::create([
            'name' => 'Assigned Department One',
            'code' => 'ASG1',
            'status' => 'active',
            'head_of_department_id' => $hod->id,
        ]);
        $secondDepartment = Department::create([
            'name' => 'Assigned Department Two',
            'code' => 'ASG2',
            'status' => 'active',
            'head_of_department_id' => $hod->id,
        ]);
        $firstProgramme = Programme::create([
            'department_id' => $firstDepartment->id,
            'level' => 'ug',
            'name' => 'Assigned Programme One',
            'code' => 'ASG-P1',
            'duration_years' => 3,
            'total_semesters' => 6,
            'status' => 'active',
        ]);
        $secondProgramme = Programme::create([
            'department_id' => $secondDepartment->id,
            'level' => 'pg',
            'name' => 'Assigned Programme Two',
            'code' => 'ASG-P2',
            'duration_years' => 2,
            'total_semesters' => 4,
            'status' => 'active',
        ]);
        $token = $hod->createToken('hod-token')->plainTextToken;

        $departments = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/academic/departments')
            ->assertStatus(200)
            ->json('departments');
        $programmes = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/academic/programmes')
            ->assertStatus(200)
            ->json('programmes');

        $this->assertEqualsCanonicalizing(
            [$firstDepartment->id, $secondDepartment->id],
            array_column($departments, 'id')
        );
        $this->assertEqualsCanonicalizing(
            [$firstProgramme->id, $secondProgramme->id],
            array_column($programmes, 'id')
        );
    }

    public function test_hod_with_multiple_assignments_can_create_only_an_assigned_department(): void
    {
        $hod = User::create([
            'name' => 'Department Creator',
            'email' => 'creator@educare.edu',
            'password' => Hash::make('Secret123!'),
            'status' => 'active',
        ]);
        $hod->roles()->attach(Role::where('name', Role::HOD)->value('id'));

        $assignedDepartment = Department::create([
            'name' => 'Creator Department One',
            'code' => 'CR1',
            'status' => 'active',
            'head_of_department_id' => $hod->id,
        ]);
        $programme = Programme::create([
            'department_id' => $assignedDepartment->id,
            'level' => 'ug',
            'name' => 'Creator Programme One',
            'code' => 'CR-P1',
            'duration_years' => 3,
            'total_semesters' => 6,
            'status' => 'active',
        ]);
        Programme::create([
            'department_id' => $assignedDepartment->id,
            'level' => 'pg',
            'name' => 'Creator Programme Two',
            'code' => 'CR-P2',
            'duration_years' => 2,
            'total_semesters' => 4,
            'status' => 'active',
        ]);
        $token = $hod->createToken('hod-token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/academic/departments', [
                'name' => 'New Assigned Department',
                'code' => 'NEW-ASG',
                'programme_id' => $programme->id,
                'head_of_department_id' => $this->admin->id,
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('department.head_of_department.id', $hod->id);
        $this->assertDatabaseHas('departments', [
            'code' => 'NEW-ASG',
            'head_of_department_id' => $hod->id,
        ]);
    }

    public function test_hod_with_one_assignment_cannot_create_a_department(): void
    {
        $hod = User::create([
            'name' => 'Single Department HOD',
            'email' => 'single-hod@educare.edu',
            'password' => Hash::make('Secret123!'),
            'status' => 'active',
        ]);
        $hod->roles()->attach(Role::where('name', Role::HOD)->value('id'));
        Department::create([
            'name' => 'Only Assigned Department',
            'code' => 'ONLY1',
            'status' => 'active',
            'head_of_department_id' => $hod->id,
        ]);
        $token = $hod->createToken('hod-token')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/academic/departments', [
                'name' => 'Not Allowed Department',
                'code' => 'NOT-ALLOWED',
            ])
            ->assertStatus(403);
    }

    public function test_non_super_admin_cannot_create_a_programme(): void
    {
        $hod = User::create([
            'name' => 'Programme Restricted HOD',
            'email' => 'programme-hod@educare.edu',
            'password' => Hash::make('Secret123!'),
            'status' => 'active',
        ]);
        $hod->roles()->attach(Role::where('name', Role::HOD)->value('id'));
        $token = $hod->createToken('hod-token')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/academic/programmes', [
                'name' => 'Restricted Programme',
                'code' => 'RESTRICTED',
                'duration_years' => 3,
                'total_semesters' => 6,
            ])
            ->assertStatus(403);
    }

    public function test_admin_can_create_department(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->postJson('/api/v1/academic/departments', [
                'name' => 'Department of Mechanical Engineering',
                'code' => 'MECH',
                'description' => 'Thermodynamics, mechanics, and design.',
                'status' => 'active',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('department.code', 'MECH')
            ->assertJsonPath('department.name', 'Department of Mechanical Engineering');

        $this->assertDatabaseHas('departments', ['code' => 'MECH']);
    }

    public function test_department_creation_requires_unique_code(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->postJson('/api/v1/academic/departments', [
                'name' => 'Duplicate Computer Science',
                'code' => 'CSE', // Already seeded
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['code']);
    }

    public function test_admin_can_create_programme_under_department(): void
    {
        $cse = Department::where('code', 'CSE')->first();

        $response = $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->postJson('/api/v1/academic/programmes', [
                'department_id' => $cse->id,
                'name' => 'Master of Computer Applications',
                'code' => 'MCA',
                'duration_years' => 2,
                'total_semesters' => 4,
                'status' => 'active',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('programme.code', 'MCA')
            ->assertJsonPath('programme.total_semesters', 4);

        $this->assertDatabaseHas('programmes', ['code' => 'MCA', 'department_id' => $cse->id]);
    }

    public function test_admin_can_create_academic_session_and_toggle_current(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->postJson('/api/v1/academic/sessions', [
                'name' => '2027-2028',
                'start_date' => '2027-08-01',
                'end_date' => '2028-05-31',
                'is_current' => true,
                'status' => 'active',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('session.is_current', true);

        // Previous current session (2026-2027) must now be false
        $prev = AcademicSession::where('name', '2026-2027')->first();
        $this->assertFalse($prev->is_current);
    }

    public function test_admin_can_create_semester_under_session(): void
    {
        $session = AcademicSession::where('name', '2026-2027')->first();

        $response = $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->postJson('/api/v1/academic/semesters', [
                'academic_session_id' => $session->id,
                'name' => 'Summer Intensive (Sem 3)',
                'semester_number' => 3,
                'start_date' => '2027-06-01',
                'end_date' => '2027-07-31',
                'is_active' => false,
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('semester.semester_number', 3);
    }

    public function test_admin_can_create_batch(): void
    {
        $programme = Programme::where('code', 'BTECH-CSE')->first();
        $session = AcademicSession::where('name', '2026-2027')->first();

        $response = $this->withHeader('Authorization', 'Bearer '.$this->adminToken)
            ->postJson('/api/v1/academic/batches', [
                'programme_id' => $programme->id,
                'academic_session_id' => $session->id,
                'name' => 'B.Tech CSE Honours — 2026',
                'code' => 'CSE-HONS-2026',
                'max_capacity' => 60,
                'status' => 'active',
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('batch.code', 'CSE-HONS-2026');
    }

    public function test_student_without_academic_manage_cannot_create_department(): void
    {
        $response = $this->withHeader('Authorization', 'Bearer '.$this->studentToken)
            ->postJson('/api/v1/academic/departments', [
                'name' => 'Unauthorized Department',
                'code' => 'UNAUTH',
            ]);

        $response->assertStatus(403);
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $response = $this->getJson('/api/v1/academic/departments');

        $response->assertStatus(401);
    }
}
