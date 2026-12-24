<?php

namespace App\Services;

use App\Models\Assignment;
use App\Models\Institution;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Reminds families of homework that is due by the end of tomorrow. Each piece is reminded of once. */
class HomeworkReminders
{
    public function __construct(private readonly Messenger $messenger)
    {
    }

    /** @return int how many students were reminded */
    public function send(): int
    {
        return Institution::where('is_active', true)->get()
            ->filter(fn (Institution $school) => $school->hasFeature('homework'))
            ->sum(fn (Institution $school) => DB::transaction(fn () => $this->sendFor($school)));
    }

    private function sendFor(Institution $school): int
    {
        // Locked so two runs at once cannot remind twice.
        $due = Assignment::whereNull('reminded_at')
            ->where('due_date', '>', now())->where('due_date', '<=', now()->addDay()->endOfDay())
            ->whereHas('course.classSection', fn ($q) => $q->where('institution_id', $school->id))
            ->orderBy('due_date')->lockForUpdate()->get()
            ->load(['course.subject', 'submissions:id,assignment_id,student_id',
                'course.students' => fn ($q) => $q->wherePivot('status', 'active')->where('students.status', 'active')->with(['user', 'guardians.user'])]);

        // One message for each child, however many subjects have homework.
        $students = $work = [];
        foreach ($due as $assignment) {
            foreach ($assignment->course->students->whereNotIn('id', $assignment->submissions->pluck('student_id')) as $student) {
                $students[$student->id] = $student;
                $work[$student->id][]   = $assignment;
            }
        }

        $this->messenger->send($school, 'homework', array_map(fn (Student $student) => [
            'student' => $student,
            'users'   => $student->guardians->pluck('user')->push($student->user),
            'title'   => 'Homework due soon',
            'body'    => $this->text($student, collect($work[$student->id])),
        ], $students));
        Assignment::whereKey($due->modelKeys())->update(['reminded_at' => now()]);

        return count($students);
    }

    private function text(Student $student, Collection $work): string
    {
        return "{$student->user->name} has homework due soon. "
            . $work->map(fn (Assignment $assignment) => "{$assignment->course->name}: {$assignment->title}, due " . $assignment->due_date->format('D d M, g:i A') . '.')->implode(' ');
    }
}
