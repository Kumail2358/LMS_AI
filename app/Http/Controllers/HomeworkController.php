<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use Illuminate\Http\Request;

/** A child's homework this term, for parents. Students hand work in on their own page. */
class HomeworkController extends Controller
{
    public function __invoke(Request $request)
    {
        [$children, $student] = $this->chosenStudent($request);

        [$toDo, $past] = ($student?->homework() ?? collect())
            ->filter(fn (Assignment $assignment) => $assignment->course->semester->is_current)
            ->partition(fn (Assignment $assignment) => in_array($assignment->state(), ['pending', 'overdue'], true));

        return view('homework.index', ['children' => $children, 'student' => $student, 'toDo' => $toDo, 'past' => $past->reverse()]);
    }
}
