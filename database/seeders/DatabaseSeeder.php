<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\GradeLevel;
use App\Models\Institution;
use App\Models\Role;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // ── Roles ────────────────────────────────────────────────────────────
        $admin   = Role::firstOrCreate(['slug' => 'admin'],   ['name' => 'Admin']);
        $teacher = Role::firstOrCreate(['slug' => 'teacher'], ['name' => 'Teacher']);
        $student = Role::firstOrCreate(['slug' => 'student'], ['name' => 'Student']);
        $parent  = Role::firstOrCreate(['slug' => 'parent'],  ['name' => 'Parent/Guardian']);

        // ── Institution ──────────────────────────────────────────────────────
        $institution = Institution::firstOrCreate(
            ['code' => 'OEA'],
            [
                'name'    => 'OmniEdu Academy',
                'address' => '123 Learning Ave, Education City',
                'email'   => 'admin@omniedu.edu',
                'phone'   => '+1 (555) 000-0001',
                'website' => 'https://omniedu.edu',
            ]
        );

        // ── Academic Year & Semester ─────────────────────────────────────────
        $academicYear = AcademicYear::firstOrCreate(
            ['name' => '2024-2025', 'institution_id' => $institution->id],
            [
                'start_date' => '2024-08-01',
                'end_date'   => '2025-05-31',
                'is_current' => true,
            ]
        );

        Semester::firstOrCreate(
            ['name' => 'First Semester', 'academic_year_id' => $academicYear->id],
            ['start_date' => '2024-08-01', 'end_date' => '2024-12-20', 'is_current' => true]
        );
        Semester::firstOrCreate(
            ['name' => 'Second Semester', 'academic_year_id' => $academicYear->id],
            ['start_date' => '2025-01-06', 'end_date' => '2025-05-31', 'is_current' => false]
        );

        // ── Grade Levels ─────────────────────────────────────────────────────
        $gradeLevelNames = [
            'Grade 7', 'Grade 8', 'Grade 9', 'Grade 10', 'Grade 11', 'Grade 12',
        ];
        foreach ($gradeLevelNames as $i => $glName) {
            GradeLevel::firstOrCreate(
                ['name' => $glName, 'institution_id' => $institution->id],
                ['order' => $i + 1]
            );
        }

        // ── Users ─────────────────────────────────────────────────────────────

        // System Admin
        User::firstOrCreate(
            ['email' => 'admin@omniedu.edu'],
            [
                'name'           => 'System Administrator',
                'password'       => Hash::make('password'),
                'role_id'        => $admin->id,
                'institution_id' => $institution->id,
                'is_active'      => true,
            ]
        );

        // Demo Teacher
        User::firstOrCreate(
            ['email' => 'teacher@omniedu.edu'],
            [
                'name'           => 'Maria Santos',
                'password'       => Hash::make('password'),
                'role_id'        => $teacher->id,
                'institution_id' => $institution->id,
                'is_active'      => true,
            ]
        );

        // Demo Student
        User::firstOrCreate(
            ['email' => 'student@omniedu.edu'],
            [
                'name'           => 'Juan Dela Cruz',
                'password'       => Hash::make('password'),
                'role_id'        => $student->id,
                'institution_id' => $institution->id,
                'is_active'      => true,
            ]
        );

        // Demo Parent
        User::firstOrCreate(
            ['email' => 'parent@omniedu.edu'],
            [
                'name'           => 'Roberto Dela Cruz',
                'password'       => Hash::make('password'),
                'role_id'        => $parent->id,
                'institution_id' => $institution->id,
                'is_active'      => true,
            ]
        );

        $this->command->info('✅  Database seeded successfully!');
        $this->command->table(
            ['Role', 'Email', 'Password'],
            [
                ['Admin',   'admin@omniedu.edu',   'password'],
                ['Teacher', 'teacher@omniedu.edu', 'password'],
                ['Student', 'student@omniedu.edu', 'password'],
                ['Parent',  'parent@omniedu.edu',  'password'],
            ]
        );
    }
}
