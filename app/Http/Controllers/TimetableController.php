<?php

namespace App\Http\Controllers;

use App\Models\Lesson;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** The weekly timetable of the signed-in teacher or student, or of a parent's child. */
class TimetableController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = Auth::user();

        if ($user->can('academics.manage')) {
            return redirect()->route('admin.timetable');
        }
        if ($user->isTeacher()) {
            return view('timetable.show', ['title' => 'My Timetable', 'by' => 'teacher',
                'lessons' => Lesson::whereHas('course', fn ($q) => $q->where('teacher_id', $user->teacher?->id ?? 0))->current()]);
        }
        abort_unless($user->isStudent() || $user->isParent(), 403);

        $children = $user->isParent() ? ($user->guardian?->students()->with('user')->get() ?? collect()) : collect([$user->student])->filter();
        $student  = $children->firstWhere('id', (int) $request->query('student')) ?? $children->first();

        return view('timetable.show', [
            'title'    => $user->isParent() && $student ? $student->user->name : 'My Timetable',
            'by'       => 'class',
            'children' => $children,
            'student'  => $student,
            'lessons'  => Lesson::whereIn('course_id', $student ? $student->courses()->wherePivot('status', 'active')->pluck('courses.id') : [])->current(),
        ]);
    }
}
