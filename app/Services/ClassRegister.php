<?php

namespace App\Services;

use App\Models\ClassSection;
use App\Models\DailyAttendance;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Saves a class's register for a day and tells parents when a child is absent. */
class ClassRegister
{
    public function __construct(private readonly Messenger $messenger)
    {
    }

    /** Students to show for some days: those in the class now, and any marked on those days who left since. */
    public function students(ClassSection $section, Carbon $from, Carbon $to): Collection
    {
        $marked = DailyAttendance::where('class_section_id', $section->id)
            ->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->distinct()->pluck('student_id');

        return Student::whereIn('id', $section->activeStudentIds()->merge($marked)->unique())->with('user')->get()->sortBy('user.name')->values();
    }

    /**
     * @param array<int, string>  $statuses by student id
     * @param array<int, ?string> $remarks  by student id
     * @return int how many families were alerted
     */
    public function save(ClassSection $section, Carbon $date, array $statuses, array $remarks, User $by): int
    {
        return DB::transaction(function () use ($section, $date, $statuses, $remarks, $by) {
            // Locked so two people saving at once cannot send the same alert twice.
            ClassSection::whereKey($section->id)->lockForUpdate()->first();

            $students = $this->students($section, $date, $date)->load('guardians.user', 'institution')->keyBy('id');
            $existing = DailyAttendance::whereIn('student_id', $students->keys())->whereDate('date', $date)->get()->keyBy('student_id');
            $alerted  = 0;

            foreach (array_intersect_key($statuses, $students->all()) as $studentId => $status) {
                $record = $existing[$studentId] ?? new DailyAttendance(['student_id' => $studentId, 'date' => $date]);
                $record->fill(['class_section_id' => $section->id, 'status' => $status, 'remarks' => $remarks[$studentId] ?? null, 'recorded_by' => $by->id]);
                $alerted += (int) $this->alert($record, $students[$studentId]);
                $record->save();
            }

            return $alerted;
        });
    }

    /** Parents hear about today's absence once, and again only if it was a mistake. */
    private function alert(DailyAttendance $record, Student $student): bool
    {
        $day = $record->date->format('d M Y');

        if ($record->status === 'absent' && !$record->alerted_at && $record->date->isToday()) {
            $record->alerted_at = now();

            return $this->notify($student, 'Absent from school', "{$student->user->name} was marked absent today, {$day}.");
        }

        if ($record->status !== 'absent' && $record->alerted_at) {
            $record->alerted_at = null;
            $this->notify($student, 'Attendance corrected', "{$student->user->name} is now marked \"{$record->status_label}\" for {$day}, not absent.");
        }

        return false;
    }

    private function notify(Student $student, string $title, string $body): bool
    {
        $this->messenger->send($student->institution, 'attendance', [['student' => $student, 'users' => $student->guardians->pluck('user'), 'title' => $title, 'body' => $body]]);

        return $student->guardians->isNotEmpty();
    }
}
