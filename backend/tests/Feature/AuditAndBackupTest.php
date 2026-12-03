<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditAndBackupTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);

        $this->admin = User::where('email', 'admin@educare.edu')->first();
        $this->student = User::where('email', 'student@educare.edu')->first();

        AuditService::log('user.login', $this->student, 'User', $this->student->id);
        AuditService::log('exam.published', $this->admin, 'Exam', 'sample-exam-id');
    }

    public function test_all_seven_specification_roles_exist_and_seed_properly(): void
    {
        $expectedRoles = [
            Role::SUPER_ADMIN,
            Role::COLLEGE_ADMIN,
            Role::DEPT_ADMIN,
            Role::HOD,
            Role::TEACHER,
            Role::STUDENT,
            Role::SUPPORT_STAFF,
        ];

        foreach ($expectedRoles as $roleName) {
            $this->assertDatabaseHas('roles', ['name' => $roleName]);
        }
    }

    public function test_admin_can_retrieve_audit_logs_and_stats(): void
    {
        $response = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/audit-logs');

        $response->assertStatus(200)
            ->assertJsonPath('total', 2);

        $statsResponse = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/audit-logs/stats');

        $statsResponse->assertStatus(200)
            ->assertJsonPath('total_events', 2);
    }

    public function test_student_cannot_retrieve_audit_logs(): void
    {
        $response = $this->actingAs($this->student, 'sanctum')
            ->getJson('/api/v1/audit-logs');

        $response->assertStatus(403);
    }

    public function test_admin_can_create_and_list_backups(): void
    {
        $createResponse = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/backups');

        $createResponse->assertStatus(201)
            ->assertJsonPath('message', 'Database snapshot created successfully.')
            ->assertJsonStructure(['backup' => ['filename', 'size_bytes', 'sha256']]);

        $listResponse = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/backups');

        $listResponse->assertStatus(200)
            ->assertJsonStructure(['database_engine', 'automated_schedule', 'data']);

        $filename = $createResponse->json('backup.filename');
        $this->actingAs($this->admin, 'sanctum')
            ->postJson("/api/v1/backups/{$filename}/verify")
            ->assertStatus(200)
            ->assertJsonPath('verification.is_valid', true);
    }

    public function test_student_cannot_manage_backups(): void
    {
        $response = $this->actingAs($this->student, 'sanctum')
            ->postJson('/api/v1/backups');

        $response->assertStatus(403);
    }

    public function test_pgsql_backup_fails_without_placeholder_when_pg_dump_unavailable(): void
    {
        $originalDefault = config('database.default');
        config([
            'database.default' => 'pgsql',
            'database.connections.pgsql.database' => '',
            'database.connections.pgsql.username' => '',
        ]);

        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('PostgreSQL connection credentials are incomplete.');
            app(\App\Services\BackupService::class)->createBackup();
        } finally {
            config(['database.default' => $originalDefault]);
        }
    }

    public function test_mysql_backup_requires_credentials(): void
    {
        $originalDefault = config('database.default');
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.database' => '',
            'database.connections.mysql.username' => '',
        ]);

        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('MySQL connection credentials are incomplete.');
            app(\App\Services\BackupService::class)->createBackup();
        } finally {
            config(['database.default' => $originalDefault]);
        }
    }

    public function test_mysql_connection_url_overrides_individual_connection_fields(): void
    {
        $originalConfig = config('database.connections.mysql');
        config([
            'database.connections.mysql.url' => 'mysql://backup%40user:secret%40pass@db.example:3307/lms_backup',
        ]);
        DB::purge('mysql');

        try {
            $resolved = DB::connection('mysql')->getConfig();

            $this->assertSame('db.example', $resolved['host']);
            $this->assertSame('3307', (string) $resolved['port']);
            $this->assertSame('lms_backup', $resolved['database']);
            $this->assertSame('backup@user', $resolved['username']);
            $this->assertSame('secret@pass', $resolved['password']);
        } finally {
            DB::purge('mysql');
            config(['database.connections.mysql' => $originalConfig]);
        }
    }

    public function test_sql_backup_verification_detects_valid_and_invalid_sql_files(): void
    {
        $service = app(\App\Services\BackupService::class);
        $dir = $service->getBackupDirectory();
        $validFile = 'test_valid_mysql_backup.sql';
        $invalidFile = 'test_invalid_mysql_backup.sql';

        file_put_contents($dir . DIRECTORY_SEPARATOR . $validFile, "-- Edu Care SQL Backup\nCREATE TABLE users (id CHAR(36));\n");
        file_put_contents($dir . DIRECTORY_SEPARATOR . $invalidFile, 'not a sql dump');

        try {
            $this->assertTrue($service->verifyBackup($validFile)['is_valid']);
            $this->assertFalse($service->verifyBackup($invalidFile)['is_valid']);
        } finally {
            @unlink($dir . DIRECTORY_SEPARATOR . $validFile);
            @unlink($dir . DIRECTORY_SEPARATOR . $invalidFile);
        }
    }

    public function test_postgres_dump_and_unknown_extension_verification_reject_invalid_archives(): void
    {
        $service = app(\App\Services\BackupService::class);
        $dir = $service->getBackupDirectory();
        $invalidDump = 'test_invalid_pgsql_backup.dump';
        $unknownExt = 'test_unknown_backup.txt';

        file_put_contents($dir . DIRECTORY_SEPARATOR . $invalidDump, 'not a postgres custom dump');
        file_put_contents($dir . DIRECTORY_SEPARATOR . $unknownExt, 'arbitrary content');

        try {
            $this->assertFalse($service->verifyBackup($invalidDump)['is_valid']);
            $this->assertFalse($service->verifyBackup($unknownExt)['is_valid']);
        } finally {
            @unlink($dir . DIRECTORY_SEPARATOR . $invalidDump);
            @unlink($dir . DIRECTORY_SEPARATOR . $unknownExt);
        }
    }

    public function test_backup_decryption_streams_the_existing_encryption_format_and_removes_stale_output(): void
    {
        $key = 'test-backup-encryption-key';
        $plaintext = str_repeat('database archive block ', 10000);
        $iv = random_bytes(16);
        $derivedKey = hash('sha256', $key, true);
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-cbc', $derivedKey, OPENSSL_RAW_DATA, $iv);
        $this->assertNotFalse($ciphertext);
        $encrypted = $iv.hash_hmac('sha256', $iv.$ciphertext, $derivedKey, true).$ciphertext;

        $source = tempnam(sys_get_temp_dir(), 'educare-backup-encrypted-');
        $destination = tempnam(sys_get_temp_dir(), 'educare-backup-decrypted-');
        $this->assertNotFalse($source);
        $this->assertNotFalse($destination);

        try {
            file_put_contents($source, $encrypted);
            file_put_contents($destination, 'stale archive');
            app(\App\Services\BackupService::class)->decryptBackupFile($source, $destination, $key);
            $this->assertSame($plaintext, file_get_contents($destination));

            $tampered = $encrypted;
            $tampered[20] = chr(ord($tampered[20]) ^ 1);
            file_put_contents($source, $tampered);
            file_put_contents($destination, 'stale archive');

            try {
                app(\App\Services\BackupService::class)->decryptBackupFile($source, $destination, $key);
                $this->fail('A backup with an invalid HMAC must not be decrypted.');
            } catch (\RuntimeException $exception) {
                $this->assertSame('Encrypted backup integrity check failed.', $exception->getMessage());
            }

            $this->assertFileDoesNotExist($destination);
        } finally {
            if (is_file($source)) {
                unlink($source);
            }
            if (is_file($destination)) {
                unlink($destination);
            }
            if (is_file($destination.'.tmp')) {
                unlink($destination.'.tmp');
            }
        }
    }
}
