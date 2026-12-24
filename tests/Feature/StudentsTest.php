<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Campus;
use App\Models\ClassSection;
use App\Models\Course;
use App\Models\GradeLevel;
use App\Models\ParentGuardian;
use App\Models\Role;
use App\Models\Semester;
use App\Models\Student;
use App\Models\User;
use App\Services\StudentImport;
use App\Support\Phone;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\SchoolTestCase;

class StudentsTest extends SchoolTestCase
{
    private function upload(array $rows, string $type = 'xlsx'): TestResponse
    {
        $rows = array_map(fn ($row) => array_values(array_replace(array_fill_keys(array_keys(StudentImport::COLUMNS), null), $row)), $rows);
        $path = tempnam(sys_get_temp_dir(), 'import');

        if ($type === 'csv') {
            $handle = fopen($path, 'w');
            foreach ([array_values(StudentImport::COLUMNS), ...$rows] as $row) {
                fputcsv($handle, $row, escape: '');
            }
            fclose($handle);
        } else {
            $book = StudentImport::template();
            $book->getActiveSheet()->fromArray($rows, null, 'A2', true);
            (new Xlsx($book))->save($path);
        }

        return $this->submitForm('/admin/students/import', route('admin.students.import.store'), [
            'file' => new UploadedFile($path, "students.{$type}", null, null, true),
        ]);
    }

    private function nextYearSection(string $grade = 'Class 8'): ClassSection
    {
        $current = AcademicYear::first();
        $year    = AcademicYear::create(['institution_id' => $current->institution_id, 'name' => 'Next', 'start_date' => $current->end_date->copy()->addDay(), 'end_date' => $current->end_date->copy()->addYear()]);
        $term    = Semester::create(['academic_year_id' => $year->id, 'name' => 'First', 'term' => 'first', 'start_date' => $year->start_date, 'end_date' => $year->end_date]);
        $section = ClassSection::create(['institution_id' => $current->institution_id, 'academic_year_id' => $year->id, 'name' => '8-A', 'capacity' => 1,
            'grade_level_id' => GradeLevel::where('name', $grade)->value('id')]);
        Course::create(['subject_id' => Course::first()->subject_id, 'class_section_id' => $section->id, 'teacher_id' => Course::first()->teacher_id, 'semester_id' => $term->id]);

        return $section;
    }

    public function test_students_and_parents_are_imported_from_excel(): void
    {
        $this->signIn('admin');
        $this->get(route('admin.students.import.template'))->assertOk()->assertDownload('students.xlsx');

        $this->upload([
            ['name' => 'Ahmed Khan', 'grade' => 'class 3', 'admission_no' => 'A-1', 'gender' => 'M', 'date_of_birth' => Date::PHPToExcel(strtotime('2016-05-04 UTC')), 'guardian_name' => 'Imran Khan', 'guardian_phone' => 3001234567],
            ['name' => 'Sara Khan', 'grade' => 'Class 5', 'gender' => 'female', 'date_of_birth' => '31/03/2014', 'guardian_name' => 'Imran Khan', 'guardian_phone' => '+92 300 1234567'],
            // Already a parent at the school, found by email.
            ['name' => 'Zoya Raza', 'grade' => 'Class 1', 'guardian_name' => 'Ali Raza', 'guardian_email' => 'Parent@omniedu.edu'],
            ['name' => 'No Parent', 'grade' => 'Class 1'],
        ])->assertSessionHas('success', '4 student(s) imported. Add them to a class section next.');

        $ahmed = Student::where('student_id', 'A-1')->sole();
        $this->assertSame(['2016-05-04', 'male', 'Class 3', null], [$ahmed->user->date_of_birth->format('Y-m-d'), $ahmed->user->gender, $ahmed->gradeLevel->name, $ahmed->user->email]);
        $this->assertSame(['Sara Khan'], $ahmed->siblings()->get()->map->name->all());
        $this->assertSame('2014-03-31', $ahmed->siblings()->first()->user->date_of_birth->format('Y-m-d'));
        $this->assertSame('03001234567', $ahmed->guardians()->sole()->user->phone);
        $this->assertCount(2, $this->user('parent')->guardian->students);
        $this->get("/admin/students/{$ahmed->id}/edit")->assertSee('Sara Khan');
    }

    public function test_csv_works_and_the_same_file_cannot_be_imported_twice(): void
    {
        $this->signIn('admin');
        $rows = [['name' => 'علی خان', 'grade' => 'Class 3', 'guardian_name' => 'Imran', 'guardian_phone' => '0300-1234567']];
        $this->upload($rows, 'csv')->assertSessionHas('success');
        $this->upload($rows, 'csv')->assertSessionHas('import_errors', ['Row 2: علی خان is already in the school.']);
        $this->assertSame(1, User::where('name', 'علی خان')->count());
    }

    public function test_one_bad_row_stops_the_whole_import(): void
    {
        $this->signIn('admin');
        $before = [User::count(), Student::count(), ParentGuardian::count()];
        $this->upload([
            ['name' => 'Good Child', 'grade' => 'Class 1', 'date_of_birth' => '2015-01-01'],
            ['name' => 'Wrong Grade', 'grade' => 'Class 99'],
            ['name' => 'Taken', 'grade' => 'Class 1', 'admission_no' => 'STU-DEMO-1', 'email' => 'student@omniedu.edu'],
            ['name' => 'Bad Date', 'grade' => 'Class 1', 'date_of_birth' => '31/02/2015'],
            ['name' => 'Bad Parent', 'grade' => 'Class 1', 'guardian_name' => 'T', 'guardian_email' => 'teacher@omniedu.edu'],
            ['name' => 'good child', 'grade' => 'Class 1', 'date_of_birth' => '01/01/2015'],
            ['grade' => 'Class 1'],
        ]);
        $errors = implode("\n", session('import_errors'));

        foreach (['Row 3: There is no grade called Class 99', 'Row 4: Admission no STU-DEMO-1 is already', 'Row 4: student@omniedu.edu is already', 'Row 5: The Date of birth must look like',
            'Row 6: teacher@omniedu.edu belongs', 'Row 7: Row 2 has the same child', 'Row 8: The Student name field is required'] as $expected) {
            $this->assertStringContainsString($expected, $errors);
        }
        $this->assertStringNotContainsString('Row 2:', $errors);
        $this->assertSame($before, [User::count(), Student::count(), ParentGuardian::count()]);
    }

    public function test_a_file_that_is_not_a_spreadsheet_is_refused(): void
    {
        $this->signIn('admin');
        $send = fn (string $name) => $this->submitForm('/admin/students/import', route('admin.students.import.store'), ['file' => UploadedFile::fake()->createWithContent($name, 'nonsense')]);
        $send('students.pdf')->assertSessionHasErrors('file');
        $send('students.xlsx')->assertSessionHas('import_errors');
        $send('students.csv')->assertSessionHas('import_errors');
    }

    public function test_a_profile_is_edited_and_leaving_frees_the_class_place(): void
    {
        $this->signIn('admin');
        $student = Student::first();
        $save = fn (array $input) => $this->submitForm("/admin/students/{$student->id}/edit", route('admin.students.update', $student), $input);

        $save(['blood_group' => 'B+', 'b_form_number' => '42201-1234567-1', 'phone' => '0300 7654321'])->assertSessionHasNoErrors();
        $this->assertSame(['B+', '03007654321'], [$student->fresh()->blood_group, $student->user->fresh()->phone]);
        $this->assertCount(2, $student->courses()->get());

        $save(['status' => 'withdrawn'])->assertSessionHasNoErrors();
        $this->assertCount(0, $student->courses()->get());
        $this->get('/admin/students')->assertDontSee('STU-DEMO-1');
        $this->get('/admin/students?status=withdrawn')->assertSee('STU-DEMO-1');
    }

    public function test_parents_are_linked_and_removed(): void
    {
        $this->signIn('admin');
        $student = Student::first();
        $page = "/admin/students/{$student->id}/edit";
        $add  = fn (array $input) => $this->submitForm($page, route('admin.students.guardians.store', $student), $input);

        $add(['guardian_name' => 'Mother'])->assertSessionHasErrors('guardian_phone');
        $add(['guardian_name' => 'Mother', 'guardian_email' => 'teacher@omniedu.edu'])->assertSessionHasErrors('guardian_email');
        $add(['guardian_name' => 'Mother', 'guardian_relation' => 'mother', 'guardian_phone' => '0321 1111111', 'guardian_email' => ''])->assertSessionHasNoErrors();
        $this->assertCount(2, $student->guardians()->get());

        $father = $this->user('parent');
        $this->submitForm($page, route('admin.students.guardians.destroy', [$student, $father->guardian]));
        $this->actingAs($father->fresh())->get("/records/{$student->id}")->assertForbidden();
    }

    public function test_a_class_is_promoted(): void
    {
        $admin   = $this->signIn('admin');
        $from    = ClassSection::first();
        $student = Student::first();
        $repeats = Student::create(['user_id' => User::factory()->create(['institution_id' => $admin->institution_id, 'role_id' => $this->user('student')->role_id])->id,
            'institution_id' => $admin->institution_id, 'grade_level_id' => $from->grade_level_id, 'student_id' => 'S-2']);
        $from->enrol(collect([$repeats->id]), $from->courses()->pluck('id'));
        $to   = $this->nextYearSection();
        $page = "/admin/promotion?from={$from->id}";

        // The new section holds one.
        $this->submitForm($page, route('admin.promotion.store', $from), ['to' => $to->id, 'student_ids' => [$student->id, $repeats->id]])->assertSessionHasErrors('student_ids');
        $this->assertCount(2, $from->activeStudentIds());

        $this->submitForm($page, route('admin.promotion.store', $from), ['to' => $to->id, 'student_ids' => [$student->id]])->assertSessionHasNoErrors();
        $this->assertSame('Class 8', $student->fresh()->gradeLevel->name);
        $this->assertSame([$student->id], $to->activeStudentIds()->all());
        $this->assertSame([$repeats->id], $from->activeStudentIds()->all());

        $this->submitForm($page, route('admin.promotion.store', $from), ['to' => 'alumni', 'student_ids' => [$repeats->id]])->assertSessionHasNoErrors();
        $this->assertSame('alumni', $repeats->fresh()->status);

        // Only students of the section, and only later years, are accepted.
        $this->post(route('admin.promotion.store', $to), ['to' => $from->id, 'student_ids' => [$student->id]])->assertSessionHasErrors('to');
        $this->post(route('admin.promotion.store', $to), ['to' => 'alumni', 'student_ids' => [$repeats->id]])->assertSessionHasErrors('student_ids.0');
    }

    public function test_campus_staff_manage_only_their_students(): void
    {
        $admin   = $this->user('admin');
        $gulshan = Campus::create(['institution_id' => $admin->institution_id, 'name' => 'Gulshan']);
        $this->actingAs(User::factory()->create(['institution_id' => $admin->institution_id, 'campus_id' => $gulshan->id, 'role_id' => Role::where('name', 'Principal')->value('id')]));
        $student = Student::first();

        $this->get('/admin/students')->assertDontSee('Hamza Ali');
        $this->get("/admin/students/{$student->id}/edit")->assertForbidden();
        $this->put(route('admin.students.update', $student), [])->assertForbidden();
        $this->post(route('admin.students.guardians.store', $student), [])->assertForbidden();
        $this->post(route('admin.promotion.store', ClassSection::first()), [])->assertForbidden();
        $this->upload([['name' => 'New Child', 'grade' => 'Class 1']])->assertSessionHasNoErrors();
        $this->assertSame($gulshan->id, Student::latest('id')->first()->campus_id);
    }

    public function test_phone_numbers_are_stored_one_way(): void
    {
        foreach (['0300-1234567', '+92 300 1234567', '00923001234567', '3001234567'] as $typed) {
            $this->assertSame('03001234567', Phone::normalise($typed));
        }
        $this->assertSame(['+442071234567', '02134567890', null], [Phone::normalise('+44 20 7123 4567'), Phone::normalise('021-34567890'), Phone::normalise(' ')]);
    }

    public function test_a_thousand_students_import_quickly(): void
    {
        $this->signIn('admin');
        $rows = [];
        foreach (range(1, 1000) as $i) {
            $rows[] = ['name' => "Child {$i}", 'grade' => 'Class 1', 'guardian_name' => 'P' . intdiv($i, 2), 'guardian_phone' => '0300' . str_pad(intdiv($i, 2), 7, '0', STR_PAD_LEFT)];
        }
        $start = microtime(true);
        $this->upload($rows)->assertSessionHas('success');
        $this->assertLessThan(20, microtime(true) - $start);
        $this->assertSame(1001, Student::count());
        $this->upload([...$rows, ['name' => 'One more', 'grade' => 'Class 1']])->assertSessionHas('import_errors', fn ($e) => str_contains($e[0], 'more than 1,000'));
    }
}
