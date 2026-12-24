<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassSection;
use App\Models\Course;
use App\Models\Department;
use App\Models\Enrollment;
use App\Models\GradeLevel;
use App\Models\Semester;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Grade levels, departments, courses, and which students take them. */
class AcademicSetupController extends Controller
{
    // ── Grade Levels ───────────────────────────────────────────────────────────

    public function gradeLevels()
    {
        $gradeLevels = GradeLevel::where('institution_id', Auth::user()->institution_id)
            ->withCount('students')
            ->orderBy('order')
            ->get();

        return view('admin.grade-levels', compact('gradeLevels'));
    }

    public function storeGradeLevel(Request $request)
    {
        $data = $request->validate([
            'name'  => ['required', 'string', 'max:100', $this->uniqueInInstitution('grade_levels')],
            'order' => 'required|integer|min:0|max:1000',
        ]);

        GradeLevel::create($data + ['institution_id' => Auth::user()->institution_id]);

        return back()->with('success', 'Grade level created.');
    }

    // ── Departments ────────────────────────────────────────────────────────────

    public function departments()
    {
        $departments = Department::where('institution_id', Auth::user()->institution_id)
            ->withCount(['teachers', 'subjects'])
            ->orderBy('name')
            ->get();

        return view('admin.departments', compact('departments'));
    }

    public function storeDepartment(Request $request)
    {
        $data = $request->validate([
            'name'      => ['required', 'string', 'max:100', $this->uniqueInInstitution('departments')],
            'code'      => 'nullable|string|max:20',
            'head_name' => 'nullable|string|max:255',
        ]);

        Department::create($data + ['institution_id' => Auth::user()->institution_id]);

        return back()->with('success', 'Department created.');
    }

    // ── Courses ────────────────────────────────────────────────────────────────

    public function courses()
    {
        $institutionId = Auth::user()->institution_id;

        return view('admin.courses', [
            'courses' => Course::whereHas('classSection', fn ($q) => $q->forStaff(Auth::user()))
                ->with(['subject', 'classSection', 'teacher.user', 'semester'])
                ->withCount('students')
                ->latest()
                ->get(),
            'subjects'      => Subject::where('institution_id', $institutionId)->orderBy('name')->get(),
            'classSections' => ClassSection::forStaff(Auth::user())->with('academicYear')->orderBy('name')->get(),
            'teachers'      => Teacher::where('institution_id', $institutionId)->workingAt(Auth::user()->campus_id)->with('user')->get()->sortBy('user.name'),
            'semesters'     => Semester::whereHas('academicYear', fn ($q) => $q->where('institution_id', $institutionId))
                ->with('academicYear')
                ->orderByDesc('start_date')
                ->get(),
        ]);
    }

    public function storeCourse(Request $request)
    {
        $data = $request->validate([
            'subject_id'       => ['required', $this->existsInInstitution('subjects')],
            'class_section_id' => ['required', $this->existsInScope('class_sections')],
            'teacher_id'       => ['required', $this->existsInInstitution('teachers')],
            'semester_id'      => 'required|integer',
            'room'             => 'nullable|string|max:50',
        ]);

        $section = ClassSection::findOrFail($data['class_section_id']);
        $this->ensureTeacherWorksAt($data['teacher_id'], $section->campus_id, 'teacher_id');

        if (!Semester::where('academic_year_id', $section->academic_year_id)->whereKey($data['semester_id'])->exists()) {
            throw ValidationException::withMessages(['semester_id' => 'Choose a semester from the same academic year as the class section.']);
        }

        if (Course::where(collect($data)->only(['subject_id', 'class_section_id', 'semester_id'])->all())->exists()) {
            throw ValidationException::withMessages(['subject_id' => 'This class section already has that subject in that semester.']);
        }

        DB::transaction(function () use ($data, $section) {
            $studentIds = $this->sectionStudentIds($section);
            $course     = Course::create($data);

            // Students already in the section take its new course as well.
            $this->enrollInCourses($section, collect([$course->id]), $studentIds);
        });

        return back()->with('success', 'Course created.');
    }

    // ── Enrolment ──────────────────────────────────────────────────────────────

    public function sectionStudents(ClassSection $classSection)
    {
        $this->ensureInScope($classSection);

        $enrolledIds = $this->sectionStudentIds($classSection);

        return view('admin.section-students', [
            'classSection' => $classSection->load(['gradeLevel', 'academicYear'])->loadCount('courses'),
            'enrolled'     => Student::whereIn('id', $enrolledIds)->with('user')->get()->sortBy('user.name'),
            'available'    => Student::where('campus_id', $classSection->campus_id)
                ->where('status', 'active')
                ->where('grade_level_id', $classSection->grade_level_id)
                ->whereNotIn('id', $this->studentIdsInYear($classSection))
                ->with('user')
                ->get()
                ->sortBy('user.name'),
        ]);
    }

    public function enrollStudents(Request $request, ClassSection $classSection)
    {
        $this->ensureInScope($classSection);

        $data = $request->validate([
            'student_ids'   => 'required|array',
            'student_ids.*' => ['distinct', $this->existsInInstitution('students')->where('campus_id', $classSection->campus_id)],
        ], [
            'student_ids.required' => 'Choose at least one student.',
        ]);

        $count = DB::transaction(function () use ($classSection, $data) {
            ClassSection::whereKey($classSection->id)->lockForUpdate()->first();

            $courseIds = $classSection->courses()->pluck('id');
            if ($courseIds->isEmpty()) {
                throw ValidationException::withMessages(['student_ids' => 'Add a course to this class section first.']);
            }

            $new = collect($data['student_ids'])->map(fn ($id) => (int) $id)->diff($this->studentIdsInYear($classSection));

            if ($this->sectionStudentIds($classSection)->count() + $new->count() > $classSection->capacity) {
                throw ValidationException::withMessages(['student_ids' => "This section holds {$classSection->capacity} students."]);
            }

            $this->enrollInCourses($classSection, $courseIds, $new);

            return $new->count();
        });

        return back()->with('success', "{$count} student(s) added to {$classSection->name}.");
    }

    public function removeStudent(ClassSection $classSection, Student $student)
    {
        $this->ensureInScope($classSection);

        $this->ensureSameInstitution($student->institution_id);

        // Kept as "dropped" so past marks and attendance still have their enrolment.
        $classSection->enrollments()->where('student_id', $student->id)->update(['status' => 'dropped']);

        return back()->with('success', "{$student->name} removed from {$classSection->name}.");
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    private function sectionStudentIds(ClassSection $section): Collection
    {
        return $section->enrollments()->where('status', 'active')->distinct()->pluck('student_id');
    }

    /** Students already placed in any section of the same academic year. */
    private function studentIdsInYear(ClassSection $section): Collection
    {
        return Enrollment::where('status', 'active')
            ->whereHas('classSection', fn ($q) => $q->where('academic_year_id', $section->academic_year_id))
            ->distinct()
            ->pluck('student_id');
    }

    private function enrollInCourses(ClassSection $section, Collection $courseIds, Collection $studentIds): void
    {
        foreach ($studentIds as $studentId) {
            foreach ($courseIds as $courseId) {
                Enrollment::updateOrCreate(
                    ['student_id' => $studentId, 'course_id' => $courseId],
                    ['class_section_id' => $section->id, 'status' => 'active', 'enrolled_at' => today()]
                );
            }
        }
    }

    private function uniqueInInstitution(string $table)
    {
        return Rule::unique($table, 'name')->where('institution_id', Auth::user()->institution_id);
    }
}
