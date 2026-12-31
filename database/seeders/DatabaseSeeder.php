<?php

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\ClassSection;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\ClassFee;
use App\Models\FeeType;
use App\Models\GradeLevel;
use App\Models\Institution;
use App\Models\ParentGuardian;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['admin' => 'Admin', 'teacher' => 'Teacher', 'student' => 'Student', 'parent' => 'Parent/Guardian'] as $slug => $name) {
            Role::firstOrCreate(['slug' => $slug], ['name' => $name]);
        }

        // The demo accounts share a well-known password, so they must never reach a live site.
        if (app()->isProduction()) {
            $this->command?->warn('Production: created roles only, without the demo school.');

            return;
        }

        $this->seedDemoSchool();
    }

    private function seedDemoSchool(): void
    {
        $institution = Institution::firstOrCreate(['code' => 'OEA'], [
            'name'     => 'OmniEdu Academy',
            'address'  => 'Main Campus',
            'city'     => 'Karachi',
            'country'  => 'Pakistan',
            'email'    => 'admin@omniedu.edu',
            'timezone' => 'Asia/Karachi',
            'currency' => 'PKR',
        ]);
        // Every feature, so the demo shows everything.
        $institution->forceFill(['plan' => 'premium'])->save();
        $inSchool = ['institution_id' => $institution->id];

        // ── Academic year: April to March, containing today ───────────────────
        $start = Carbon::create(today()->month >= 4 ? today()->year : today()->year - 1, 4, 1);
        $year  = AcademicYear::firstOrCreate(
            $inSchool + ['name' => $start->year . '-' . ($start->year + 1)],
            ['start_date' => $start, 'end_date' => $start->copy()->addYear()->subDay(), 'is_current' => true]
        );

        $secondTerm = $start->copy()->addMonths(6);
        $inSecond   = today()->gte($secondTerm);
        $first = Semester::firstOrCreate(
            ['academic_year_id' => $year->id, 'name' => 'First Term'],
            ['term' => 'first', 'start_date' => $start, 'end_date' => $secondTerm->copy()->subDay(), 'is_current' => !$inSecond]
        );
        $second = Semester::firstOrCreate(
            ['academic_year_id' => $year->id, 'name' => 'Second Term'],
            ['term' => 'second', 'start_date' => $secondTerm, 'end_date' => $year->end_date, 'is_current' => $inSecond]
        );

        // ── Classes and subjects ──────────────────────────────────────────────
        foreach (range(1, 10) as $number) {
            GradeLevel::firstOrCreate($inSchool + ['name' => "Class {$number}"], ['order' => $number]);
        }
        $grade      = GradeLevel::where($inSchool + ['name' => 'Class 7'])->first();
        $department = Department::firstOrCreate($inSchool + ['name' => 'Science'], ['code' => 'SCI']);

        // ── People ────────────────────────────────────────────────────────────
        $this->user($institution, 'admin', 'admin@omniedu.edu', 'Ayesha Khan');

        $teacher = Teacher::firstOrCreate(
            ['user_id' => $this->user($institution, 'teacher', 'teacher@omniedu.edu', 'Bilal Ahmed')->id],
            $inSchool + ['department_id' => $department->id, 'employee_id' => 'EMP-DEMO-1']
        );
        $student = Student::firstOrCreate(
            ['user_id' => $this->user($institution, 'student', 'student@omniedu.edu', 'Hamza Ali')->id],
            $inSchool + ['grade_level_id' => $grade->id, 'student_id' => 'STU-DEMO-1', 'admission_date' => $start]
        );
        $guardian = ParentGuardian::firstOrCreate(
            ['user_id' => $this->user($institution, 'parent', 'parent@omniedu.edu', 'Ali Raza')->id],
            ['relation' => 'father']
        );
        $guardian->students()->syncWithoutDetaching([$student->id => ['is_primary' => true]]);

        // ── One class with two courses ────────────────────────────────────────
        $section = ClassSection::firstOrCreate(
            $inSchool + ['academic_year_id' => $year->id, 'name' => '7-A'],
            ['grade_level_id' => $grade->id, 'capacity' => 30, 'class_teacher_id' => $teacher->id]
        );
        foreach (['Mathematics' => 'MATH', 'Science' => 'SCI'] as $name => $code) {
            $subject = Subject::firstOrCreate($inSchool + ['name' => $name], ['code' => $code, 'department_id' => $department->id]);
            $course  = Course::firstOrCreate([
                'subject_id'       => $subject->id,
                'class_section_id' => $section->id,
                'teacher_id'       => $teacher->id,
                'semester_id'      => ($inSecond ? $second : $first)->id,
            ]);
            Enrollment::firstOrCreate(
                ['student_id' => $student->id, 'course_id' => $course->id],
                ['class_section_id' => $section->id, 'enrolled_at' => $start]
            );
        }

        $tuition   = FeeType::firstOrCreate($inSchool + ['name' => 'Tuition Fee'], ['default_amount' => 5000, 'frequency' => 'monthly', 'is_tuition' => true]);
        $transport = FeeType::firstOrCreate($inSchool + ['name' => 'Transport Fee'], ['default_amount' => 2000, 'frequency' => 'monthly', 'is_mandatory' => false]);
        foreach ([[$tuition, 5000], [$transport, 2000]] as [$type, $amount]) {
            ClassFee::firstOrCreate(['campus_id' => $student->campus_id, 'grade_level_id' => $student->grade_level_id, 'fee_type_id' => $type->id], ['amount' => $amount]);
        }

        $this->command?->table(['Role', 'Email', 'Password'], [
            ['Admin',   'admin@omniedu.edu',   'password'],
            ['Teacher', 'teacher@omniedu.edu', 'password'],
            ['Student', 'student@omniedu.edu', 'password'],
            ['Parent',  'parent@omniedu.edu',  'password'],
        ]);
    }

    private function user(Institution $institution, string $role, string $email, string $name): User
    {
        return User::firstOrCreate(['email' => $email], [
            'name'           => $name,
            'password'       => Hash::make('password'),
            'role_id'        => Role::where('slug', $role)->value('id'),
            'institution_id' => $institution->id,
            'is_active'      => true,
        ]);
    }
}
