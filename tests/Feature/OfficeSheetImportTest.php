<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\BookReceipt;
use App\Models\ClassFee;
use App\Models\ClassSection;
use App\Models\Course;
use App\Models\FeeType;
use App\Models\GradeLevel;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use App\Services\OfficeSheets;
use App\Services\ReceiptBook;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\SchoolTestCase;

/** The office's two workbooks, made small here with children who do not exist. */
class OfficeSheetImportTest extends SchoolTestCase
{
    private const PAGE = '/admin/students/import/workbooks';

    /** GR => sheet, name, father, phone, fee on the class sheet, fees in the register, the months owed, girl or boy */
    private array $children = [
        101 => ['M1', 'Test Asad', 'MUHAMMAD FARID ONE', '03001110001', 1500, [1100, 400, 0], 1, 'boy'],
        102 => ['IA', 'Test Bina', 'FAREED ONE', '3001110001', 1050, [1100, 300, 200], 2, 'girl'],
        103 => ['IA', 'Test Danish', 'KASHIF TWO', '03001110001', 1600, [1100, 300, 200], -1, 'boy'],
        104 => ['IB', 'Test Erum', 'KASHIF TWO', null, 1600, [1100, 300, 200], 3, 'girl'],
        105 => ['IB', 'Test Faraz', 'JAWAD THREE', '021123', 0, [1100, 300, 200], 0, 'boy'],
    ];

    /** receipt, day, GR, month, amount */
    private array $receipts = [
        [90, '20/12', 101, '2026-04', 1500], [101, '05/04', 101, '2026-05', 1500],
        [102, '06/04', 102, '2026-04', 1050], [103, '07/04', 103, '2026-04', 1600], [103, '07/04', 103, '2026-05', 1600],
        // The second month is paid ahead.
        [110, '10/06', 103, '2026-06', 1600], [110, '10/06', 103, '2026-07', 1600],
        // Left the school: in the register and on no class sheet.
        [104, '08/04', 199, '2026-04', 1600],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-15 10:00');
        AcademicYear::query()->update(['name' => '2026-2027', 'start_date' => '2026-04-01', 'end_date' => '2027-03-31', 'is_current' => true]);
        // The demo school's own prices would be extra fees here.
        ClassFee::query()->delete();
        FeeType::query()->delete();
    }

    private function file(array $sheets, string $name): UploadedFile
    {
        $book = new Spreadsheet();
        $book->removeSheetByIndex(0);
        foreach ($sheets as $title => $cells) {
            $sheet = $book->createSheet()->setTitle((string) $title);
            foreach ($cells as $cell => $value) {
                $sheet->setCellValue($cell, $value);
            }
        }
        (new Xlsx($book))->save($path = tempnam(sys_get_temp_dir(), 'book'));

        return new UploadedFile($path, $name, null, null, true);
    }

    private function schoolSheet(): UploadedFile
    {
        $sheets = $rows = [];
        foreach ($this->children as $gr => [$sheet, $name, $father, , $fee, , $owes, $gender]) {
            $sheets[$sheet] ??= ['B1' => 'Fee Collections', 'H1' => $sheet, 'Q1' => 2026, 'T1' => 3];
            $rows[$sheet]     = ($rows[$sheet] ?? 3) + 2;
            $row              = $rows[$sheet];
            $sheets[$sheet]  += ["A{$row}" => ($row - 3) / 2, "B{$row}" => $gr, "C{$row}" => $name, ($gender === 'boy' ? 'D' : 'E') . $row => 1, "F{$row}" => $father,
                "T{$row}" => $owes, "U{$row}" => $fee, "V{$row}" => "=T{$row}*U{$row}", 'B' . ($row + 1) => $gr];
        }
        $rect = ['B1' => 'DATE'];
        foreach ($this->receipts as $index => [$receipt, $day, $gr, $month, $amount]) {
            $row   = $index + 2;
            $rect += ["B{$row}" => $day, "C{$row}" => $gr, "D{$row}" => $receipt, "G{$row}" => Date::PHPToExcel(strtotime("{$month}-01 UTC")), "Q{$row}" => $amount];
        }

        return $this->file($sheets + ['RectData' => $rect, 'Notes' => ['A1' => 'Not read']], 'school.xlsx');
    }

    private function collection(): UploadedFile
    {
        $rows = [];
        $row  = 5;
        foreach ($this->children + [199 => ['IA', 'Test Gone', 'LEFT FOUR', '03001110009', 1600, [1100, 300, 200], 0, 'boy']] as $gr => [$sheet, $name, $father, $phone, , $fees]) {
            $rows += ["C{$row}" => $gr, "D{$row}" => $sheet, "E{$row}" => $name, "F{$row}" => $father, "G{$row}" => '21-09-2019', "H{$row}" => '01-04-2025',
                "J{$row}" => $phone, "L{$row}" => $fees[0], "M{$row}" => $fees[1], "N{$row}" => $fees[2]];
            $row++;
        }
        // An old class list below the register repeats a number with an old fee.
        $rows += ["C{$row}" => 101, "E{$row}" => 'Old Name', "L{$row}" => 1];

        return $this->file(['GR202627' => $rows, '1617' => ['A2' => '05/04', 'B2' => 101, 'C2' => 101, 'F2' => Date::PHPToExcel(strtotime('2026-06-01 UTC'))]], 'collection.xlsx');
    }

    private function upload(array $files = []): TestResponse
    {
        return $this->submitForm(self::PAGE, route('admin.students.workbooks.check'), $files + ['school_sheet' => $this->schoolSheet(), 'collection' => $this->collection()]);
    }

    private function confirm(): TestResponse
    {
        return $this->submitForm(self::PAGE . '/check', route('admin.students.workbooks.store'));
    }

    private function student(int $gr): Student
    {
        return Student::where('student_id', $gr)->sole();
    }

    public function test_both_workbooks_become_students_bills_and_receipts(): void
    {
        $this->signIn('admin');
        $before  = Student::count();
        $details = $this->file(['OLD' => ['C1' => 'GR #', 'D1' => 'NAME', 'F1' => 'FATHER CNIC #', 'Y1' => 'STUDENT B FORM #', 'I1' => 'ADDRESS',
            'C2' => 101, 'D2' => 'Test Asad', 'F2' => '42000-0000000-1', 'Y2' => '42000-0000000-2',
            // The number was given to someone else since.
            'C3' => 102, 'D3' => 'Quite Different', 'Y3' => '42000-0000000-3']], 'older.xlsx');

        $this->upload(['details' => $details])->assertRedirect(route('admin.students.workbooks.preview'))->assertSessionHasNoErrors();
        $this->assertSame([$before, 0], [Student::count(), Invoice::whereNotNull('billing_month')->whereHas('student', fn ($q) => $q->where('student_id', '101'))->count()]);
        $this->assertStringNotContainsString('Test Asad', (string) Cache::get('office-import:' . $this->user('admin')->id));

        // 101 owes June, 102 May and June, 104 all three months: 1,500 + 2,100 + 4,800.
        $this->get(self::PAGE . '/check')->assertOk()->assertSee(['Rs. 5,750.00', 'Rs. 8,400.00', 'I goes into Class 1', 'New grade levels: M1.',
            'GR 105 has no fee on the sheet IB and 1,600 in the register', 'on no class sheet: GR 199. They are added as withdrawn', 'Receipt 101 differs. The School Sheet has GR 101, May 2026, the Collection workbook has GR 101, Jun 2026',
            'GR 103 has paid 1,600 for months that are not due yet', '03001110001 is the phone of MUHAMMAD FARID ONE (GR 101) and KASHIF TWO (GR 103)', 'The student details file filled in 2 missing details'], false);

        $this->confirm()->assertRedirect(route('admin.students'))->assertSessionHas('success');
        $this->assertSame([5, 1], [Student::whereIn('student_id', array_keys($this->children))->where('status', 'active')->count(), Student::where('student_id', '199')->where('status', 'withdrawn')->count()]);

        // Students, with their class, their place and their parent.
        [$asad, $bina, $danish] = [$this->student(101), $this->student(102), $this->student(103)];
        $this->assertSame(['Test Asad', 'male', '2019-09-21', '2025-04-01', 'M1', '42000-0000000-2'], [$asad->name, $asad->user->gender, $asad->user->date_of_birth->format('Y-m-d'), $asad->admission_date->format('Y-m-d'), $asad->gradeLevel->name, $asad->b_form_number]);
        $this->assertSame(['Class 1', null], [$bina->gradeLevel->name, $bina->b_form_number]);
        $this->assertSame(['A', 'B'], [$bina->enrollments->sole()->classSection->name, $this->student(104)->enrollments->sole()->classSection->name]);
        // One father with two spellings is one parent. Another father on the same phone is not.
        $this->assertSame([$bina->id], $asad->siblings()->pluck('id')->all());
        $this->assertCount(0, $danish->siblings()->get());
        $this->assertSame(['03001110001', '42000-0000000-1'], [$asad->guardians->sole()->user->phone, $asad->guardians->sole()->cnic]);

        // Bills: half of the tuition comes off, and a month paid ahead has its bill already.
        $this->assertSame([50.0, 0.0, 100.0], [(float) $bina->tuition_discount_percent, (float) $danish->tuition_discount_percent, (float) $this->student(105)->fee_discount_percent]);
        $bill = $bina->invoices()->whereDate('billing_month', '2026-05-01')->sole();
        $this->assertSame(['1600.00', '1050.00', 'pending', '2026-05-10', 3], [$bill->amount, $bill->net_amount, $bill->status, $bill->due_date->format('Y-m-d'), $bill->items->count()]);
        $this->assertSame('Half fee', $bill->discount_lines[0]['name']);
        $this->assertSame(['2026-04', '2026-05', '2026-06', '2026-07'], $danish->invoices()->orderBy('billing_month')->get()->map(fn ($bill) => $bill->billing_month->format('Y-m'))->all());
        $this->assertSame(1, $this->student(199)->invoices()->count());

        // Receipts: the winter before April belongs to the year before.
        $early = Payment::whereRelation('bookReceipt', 'number', 90)->sole();
        $this->assertSame(['2025-12-20', 'cash'], [$early->paid_at->format('Y-m-d'), $early->gateway]);
        $this->assertCount(2, Payment::whereRelation('bookReceipt', 'number', 110)->first()->onReceipt());
        $this->assertSame(111, app(ReceiptBook::class)->next($asad->campus_id));

        $this->get("/fees/{$danish->id}")->assertOk();
        $this->get('/admin/fee-management/class-sheet')->assertOk();
        $this->get('/admin/fee-management/class-summary')->assertOk();
        $this->assertNull(Cache::get('office-import:' . $this->user('admin')->id));

        // The same files again are refused.
        $this->upload();
        $this->get(self::PAGE . '/check')->assertSee('6 of these GR numbers are already in OmniEdu')->assertDontSee(route('admin.students.workbooks.store'));
    }

    public function test_a_section_without_courses_holds_students_until_it_gets_one(): void
    {
        $this->signIn('admin');
        $this->upload();
        $this->confirm()->assertSessionHasNoErrors();
        $section = $this->student(102)->enrollments->sole()->classSection;

        // A child who joins later gets a place in the same way.
        $late = Student::first();
        $late->enrollments()->delete();
        $late->update(['grade_level_id' => $section->grade_level_id, 'campus_id' => $section->campus_id]);
        $this->post(route('admin.class-sections.enroll', $section), ['student_ids' => [$late->id]])->assertSessionHasNoErrors();
        $this->assertCount(3, $section->activeStudentIds());

        $course = Course::first();
        $this->post(route('admin.courses.store'), ['subject_id' => $course->subject_id, 'class_section_id' => $section->id, 'teacher_id' => $course->teacher_id, 'semester_id' => $course->semester_id])->assertSessionHasNoErrors();
        $this->assertSame(3, $section->courses()->sole()->enrollments()->count());
        $this->assertCount(3, $section->activeStudentIds());
        $this->get("/admin/class-sections/{$section->id}/students")->assertOk()->assertSee('3 of 40 places used');
    }

    public function test_one_number_on_two_receipts_changes_for_one_child_only(): void
    {
        $this->receipts[] = [110, '10/06', 101, '2026-06', 1500];
        $this->children[101][6] = 0;
        $this->signIn('admin');
        $this->upload();
        $this->get(self::PAGE . '/check')->assertSee('Receipt 110 is used for GR 101 and GR 103. Both keep it.');
        $this->confirm()->assertSessionHasNoErrors();

        $of   = fn (int $gr) => Payment::whereRelation('bookReceipt', 'number', 110)->whereRelation('invoice', 'student_id', $this->student($gr)->id)->get();
        $asad = $of(101)->sole();
        $this->assertCount(1, $asad->onReceipt());

        app(ReceiptBook::class)->assign($asad->onReceipt(), $this->student(101)->campus_id, 300, 'book_number');
        $this->assertSame(300, $asad->fresh()->bookReceipt->number);
        $this->assertCount(2, $of(103));

        Payment::whereKey($asad->id)->update(['book_receipt_id' => BookReceipt::where('number', 110)->value('id')]);
        app(ReceiptBook::class)->assign($asad->fresh()->onReceipt(), $this->student(101)->campus_id, null, 'book_number');
        $this->assertNull($asad->fresh()->book_receipt_id);
        $this->assertCount(2, $of(103));
    }

    public function test_what_does_not_add_up_stops_the_import(): void
    {
        $this->signIn('admin');
        $this->receipts = [...$this->receipts, [120, '10/06', 104, '2026-04', 900], [121, '10/06', 101, '2026-04', 1500], [122, '10/06', 777, '2026-04', 1500], [123, '10/12', 102, '2026-05', 1050], [null, '10/06', 102, '2026-06', 1050]];
        $this->children[102][4] = 1700;
        $this->upload();
        $this->get(self::PAGE . '/check')->assertSee(['GR 104 paid 900 for 2026-04, and the fee is 1,600.', 'GR 101 has two receipts for 2026-04: 90 and 121.', 'GR 777, who is not in the register',
            'still to come', 'has no receipt number', 'GR 102 pays 1,700, which is not the fee of class I'])->assertDontSee(route('admin.students.workbooks.store'));

        // Not even by sending the form by hand.
        $students = Student::count();
        $token    = app(\App\Http\Controllers\Admin\OfficeSheetImportController::class);
        $this->post(route('admin.students.workbooks.store'), ['token' => (fn () => $this->kept()['token'])->call($token)])->assertSessionHasErrors('import');
        $this->assertSame($students, Student::count());

        $this->delete(route('admin.students.workbooks.destroy'));
        $this->get(self::PAGE . '/check')->assertRedirect(route('admin.students.workbooks'));
    }

    public function test_fees_and_years_that_would_clash_are_named(): void
    {
        $this->signIn('admin');
        $school = $this->user('admin')->institution_id;
        $class  = ['campus_id' => Student::first()->campus_id, 'grade_level_id' => GradeLevel::where('name', 'Class 1')->value('id')];
        $type   = fn (string $name, array $more = []) => FeeType::create($more + ['institution_id' => $school, 'name' => $name, 'frequency' => 'monthly', 'is_mandatory' => true]);
        ClassFee::create($class + ['fee_type_id' => $type('School Tuition', ['is_tuition' => true])->id, 'amount' => 900]);
        $lab = ClassFee::create($class + ['fee_type_id' => $type('Lab Fee')->id, 'amount' => 50]);
        $annual = $type('Annual Charges', ['frequency' => 'annually']);
        AcademicYear::query()->update(['start_date' => '2025-04-01', 'end_date' => '2026-03-31']);

        $this->upload();
        $this->get(self::PAGE . '/check')->assertSee(['School Tuition of Class 1 changes from 900 to 1,100.', 'These classes also pay Lab Fee every month', 'Your fee type Annual Charges is not monthly', 'No academic year covers April 2026 to March 2027']);

        $lab->delete();
        $annual->update(['frequency' => 'monthly']);
        AcademicYear::query()->update(['start_date' => '2026-04-01', 'end_date' => '2027-03-31']);
        $this->confirm()->assertSessionHasNoErrors();
        $this->assertSame(['School Tuition', 'Annual Charges', 'Computer Fee'], $this->student(104)->invoices()->first()->items()->orderBy('id')->pluck('name')->all());
        $this->assertSame(1, FeeType::where('name', 'Annual Charges')->count());
    }

    public function test_wrong_files_and_wrong_people_are_refused(): void
    {
        $this->signIn('admin');
        $this->upload(['school_sheet' => $this->collection()])->assertSessionHasErrors('school_sheet');
        $this->upload(['collection' => $this->schoolSheet()])->assertSessionHasErrors('collection');
        $this->upload(['school_sheet' => UploadedFile::fake()->createWithContent('school.xlsx', 'nonsense')])->assertSessionHasErrors('school_sheet');
        $this->upload(['school_sheet' => UploadedFile::fake()->create('school.pdf')])->assertSessionHasErrors('school_sheet');

        // A page that was open before a newer upload cannot confirm it.
        $this->upload();
        $this->post(route('admin.students.workbooks.store'), ['token' => 'old'])->assertRedirect(route('admin.students.workbooks'))->assertSessionHas('error');

        $this->signIn('teacher');
        $this->get(self::PAGE)->assertForbidden();
        $office = User::factory()->create(['institution_id' => $this->user('admin')->institution_id,
            'role_id' => \App\Models\Role::create(['institution_id' => $this->user('admin')->institution_id, 'name' => 'Desk', 'slug' => 'desk', 'permissions' => ['students.view', 'students.manage']])->id]);
        $this->actingAs($office)->get(self::PAGE)->assertForbidden();
        $this->get('/admin/students/import')->assertOk()->assertDontSee(route('admin.students.workbooks'));
    }

    public function test_names_are_compared_the_way_the_office_spells_them(): void
    {
        $this->assertTrue(OfficeSheets::sameName('SAMPLE WAHID', 'Sample Waheed'));
        $this->assertTrue(OfficeSheets::sameName('MUHAMMAD SAMPLE', 'M. SAMPLE'));
        $this->assertFalse(OfficeSheets::sameName('MUHAMMAD SAMPLE', 'MUHAMMAD OTHER'));
        $this->assertFalse(OfficeSheets::sameName('', ''));
        $this->assertSame(['VII', 'VII', 'M3'], [OfficeSheets::gradeKey('Class 7'), OfficeSheets::gradeKey('Grade vii'), OfficeSheets::gradeKey('M3')]);
    }
}
