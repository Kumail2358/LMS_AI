<?php

namespace Tests\Feature;

use App\Models\ClassSection;
use App\Models\Course;
use App\Models\Exam;
use App\Models\ExamMark;
use App\Models\ExamPaper;
use App\Models\Institution;
use App\Models\Notification;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use App\Services\ReportCards;
use Tests\SchoolTestCase;

class ExamsTest extends SchoolTestCase
{
    private function section(): ClassSection
    {
        return ClassSection::first();
    }

    private function subject(string $name): Subject
    {
        return Subject::where('name', $name)->firstOrFail();
    }

    /** An exam with Mathematics (100, pass 40) and Science (50, pass 20) for the demo class. */
    private function exam(): Exam
    {
        $exam = Exam::create(['institution_id' => $this->section()->institution_id, 'academic_year_id' => $this->section()->academic_year_id, 'name' => 'First Term']);
        foreach (['Mathematics' => [100, 40], 'Science' => [50, 20]] as $name => [$total, $pass]) {
            $exam->papers()->create(['grade_level_id' => $this->section()->grade_level_id, 'subject_id' => $this->subject($name)->id, 'total_marks' => $total, 'pass_marks' => $pass]);
        }

        return $exam;
    }

    private function classmate(): Student
    {
        $first   = Student::first();
        $user    = User::factory()->create(['institution_id' => $first->institution_id, 'role_id' => $first->user->role_id]);
        $student = Student::create(['user_id' => $user->id, 'institution_id' => $first->institution_id, 'grade_level_id' => $first->grade_level_id, 'student_id' => "S-{$user->id}"]);
        $this->section()->enrol(collect([$student->id]), $this->section()->courses()->pluck('id'));

        return $student;
    }

    private function score(Exam $exam, string $subject, Student $student, ?float $marks): void
    {
        $exam->papers()->where('subject_id', $this->subject($subject)->id)->sole()->marks()->create(['student_id' => $student->id, 'marks' => $marks]);
    }

    public function test_the_office_sets_papers_and_clashes_are_refused(): void
    {
        $this->signIn('admin');
        $this->submitForm(route('admin.exams'), route('admin.exams.store'), ['name' => 'Mid Year'])->assertSessionHasNoErrors();
        $this->submitForm(route('admin.exams'), route('admin.exams.store'), ['name' => 'Mid Year'])->assertSessionHasErrors('name');
        $exam  = Exam::sole();
        $page  = route('admin.exams.show', ['exam' => $exam, 'grade' => $this->section()->grade_level_id]);
        $day   = $exam->academicYear->start_date->addMonth()->toDateString();
        $paper = fn (string $subject, array $fields) => collect($fields)->mapWithKeys(fn ($value, $key) => ["papers[{$this->subject($subject)->id}][{$key}]" => $value])->all();
        $save  = fn (array $input) => $this->submitForm($page, route('admin.exams.papers', $exam), $input);
        $maths = ['total_marks' => 100, 'pass_marks' => 40, 'date' => $day, 'starts_at' => '09:00', 'ends_at' => '11:00'];

        $save($paper('Mathematics', $maths) + $paper('Science', ['starts_at' => '10:30', 'ends_at' => '12:00'] + $maths))->assertSessionHasErrors('papers');
        $save($paper('Mathematics', ['pass_marks' => 101] + $maths))->assertSessionHasErrors();
        $save($paper('Mathematics', ['ends_at' => '08:00'] + $maths))->assertSessionHasErrors();
        $this->assertSame(0, ExamPaper::count());

        $save($paper('Mathematics', $maths) + $paper('Science', ['starts_at' => '11:00', 'ends_at' => '12:00', 'room' => 'Hall'] + $maths))->assertSessionHasNoErrors();
        $this->assertSame(2, ExamPaper::count());

        // A paper with marks can grow but not shrink below them or go away.
        $this->score($exam, 'Mathematics', Student::first(), 80);
        $save($paper('Mathematics', ['total_marks' => 75]))->assertSessionHasErrors('papers');
        $save($paper('Mathematics', ['total_marks' => '', 'pass_marks' => '']))->assertSessionHasErrors('papers');
        $save($paper('Mathematics', $maths) + $paper('Science', ['total_marks' => '', 'pass_marks' => '']))->assertSessionHasNoErrors();
        $this->assertSame(1, ExamPaper::count());
        $this->delete(route('admin.exams.destroy', $exam))->assertSessionHasErrors('exam');
    }

    public function test_a_teacher_enters_marks_only_for_their_subject_until_results_are_published(): void
    {
        $exam    = $this->exam();
        $paper   = $exam->papers()->where('subject_id', $this->subject('Mathematics')->id)->sole();
        $student = Student::first();
        $second  = $this->classmate();
        $url     = route('exams.marks', [$exam, $paper, $this->section()]);
        $save    = route('exams.marks.save', [$exam, $paper, $this->section()]);

        $this->signIn('teacher');
        $this->get(route('exams'))->assertOk()->assertSee($url);
        $this->submitForm($url, $save, ["marks[{$student->id}]" => 101])->assertSessionHasErrors();
        $this->submitForm($url, $save, ["marks[{$student->id}]" => 77.5, "absent[{$second->id}]" => 1])->assertSessionHasNoErrors();
        $this->assertSame([[$student->id, 77.5], [$second->id, null]], ExamMark::orderBy('student_id')->get()->map(fn ($mark) => [$mark->student_id, $mark->marks])->all());

        // Emptying a box takes the mark away again.
        $this->submitForm($url, $save, ["marks[{$student->id}]" => ''])->assertSessionHasNoErrors();
        $this->assertSame([$second->id], ExamMark::pluck('student_id')->all());

        $exam->update(['results_published_at' => now()]);
        $this->get($url)->assertOk()->assertDontSee('Save Marks');
        $this->post($save, ['marks' => [$student->id => 90]])->assertForbidden();
        $this->signIn('admin');
        $this->submitForm($url, $save, ["marks[{$student->id}]" => 60])->assertSessionHasNoErrors();

        $exam->update(['results_published_at' => null]);
        Course::query()->update(['teacher_id' => \App\Models\Teacher::create(['user_id' => User::factory()->create(['institution_id' => $exam->institution_id])->id, 'institution_id' => $exam->institution_id, 'employee_id' => 'T-9'])->id]);
        $this->signIn('teacher');
        $this->get($url)->assertForbidden();
        foreach (['student', 'parent'] as $role) {
            $this->signIn($role);
            $this->get($url)->assertForbidden();
            $this->get(route('exams.cards', [$exam, $this->section()]))->assertForbidden();
        }
    }

    public function test_report_cards_add_up_and_rank_the_class(): void
    {
        $exam = $this->exam();
        [$a, $b, $c, $d] = [Student::first(), $this->classmate(), $this->classmate(), $this->classmate()];
        foreach ([[$a, 90, 45], [$b, 80, 40], [$c, 80, 40]] as [$student, $maths, $science]) {
            $this->score($exam, 'Mathematics', $student, $maths);
            $this->score($exam, 'Science', $student, $science);
        }
        $this->score($exam, 'Mathematics', $d, 75);
        $this->score($exam, 'Science', $d, null);

        $cards = app(ReportCards::class)->forSection($exam, $this->section());
        $pick  = fn (Student $student) => array_values(array_intersect_key($cards[$student->id], array_flip(['obtained', 'total', 'percent', 'grade', 'complete', 'passed', 'position', 'of'])));
        $this->assertEquals([135, 150, 90, 'A+', true, true, 1, 4], $pick($a));
        $this->assertEquals([120, 150, 80, 'A', true, true, 2, 4], $pick($b));
        $this->assertEquals(2, $cards[$c->id]['position']);
        $this->assertEquals([75, 150, 50, 'D', true, false, 4, 4], $pick($d));

        $late = $this->classmate();
        $this->assertFalse(app(ReportCards::class)->forSection($exam, $this->section())[$late->id]['complete']);
        $this->signIn('admin');
        $this->get(route('exams.cards', [$exam, $this->section()]))->assertOk()->assertSee('1 card(s) still have marks missing')->assertSee('1 of 4')->assertSee('Absent');
    }

    public function test_families_see_only_what_is_published_and_only_their_own_child(): void
    {
        $exam  = $this->exam();
        $child = Student::first();
        $other = $this->classmate();
        $this->score($exam, 'Mathematics', $child, 77);
        $card  = route('exams.card', [$exam, $child]);

        $this->signIn('parent');
        $this->get(route('exams'))->assertOk()->assertDontSee('First Term');
        $this->get($card)->assertForbidden();

        $this->signIn('admin');
        $this->submitForm(route('admin.exams.show', $exam), route('admin.exams.publish', $exam))->assertSessionHasNoErrors();
        $this->post(route('admin.exams.publish', $exam), ['what' => 'date_sheet', 'show' => 1]);
        $this->assertSame(1, Notification::where('user_id', $this->user('parent')->id)->where('type', 'exam')->count());
        $this->signIn('parent');
        $this->get(route('exams'))->assertSee('First Term')->assertSee('Mathematics')->assertDontSee($card);
        $this->get($card)->assertForbidden();

        $exam->update(['results_published_at' => now()]);
        foreach (['parent', 'student'] as $role) {
            $this->signIn($role);
            $this->get(route('exams'))->assertSee($card);
            $this->get($card)->assertOk()->assertSee('77')->assertDontSee($other->student_id);
            $this->get(route('exams.card', [$exam, $other]))->assertForbidden();
        }
    }

    public function test_a_school_sets_its_own_grades_and_cannot_touch_another_schools_exam(): void
    {
        $admin = $this->signIn('admin');
        $page  = route('admin.exams');
        $this->submitForm($page, route('admin.exams.scale'), ['scale[5][min]' => 10])->assertSessionHasErrors('scale');
        $this->submitForm($page, route('admin.exams.scale'), ['scale[0][grade]' => 'S', 'scale[0][min]' => 95, 'scale[5][min]' => 0])->assertSessionHasNoErrors();
        $this->assertSame(['S', 'A', 'F'], array_map(fn ($percent) => $admin->institution->fresh()->gradeFor($percent), [95, 94.9, 0]));

        $school = Institution::create(['name' => 'Other', 'code' => 'OTH']);
        $year   = $school->academicYears()->create(['name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']);
        $theirs = Exam::create(['institution_id' => $school->id, 'academic_year_id' => $year->id, 'name' => 'Theirs']);
        $this->get(route('admin.exams.show', $theirs))->assertForbidden();
        $this->delete(route('admin.exams.destroy', $theirs))->assertForbidden();
        $this->post(route('admin.exams.publish', $theirs), ['what' => 'results', 'show' => 1])->assertForbidden();
        $this->post(route('admin.exams.store'), ['name' => 'X', 'academic_year_id' => $year->id])->assertSessionHasErrors('academic_year_id');
    }
}
