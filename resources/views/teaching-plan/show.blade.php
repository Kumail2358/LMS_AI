@extends('layouts.app')
@section('title', 'Weekly Plan')

@section('content')
@php
$lessons    = $course->classSection->gradeLevel && $course->semester->is_current && auth()->user()->can('feature', 'ai-lessons') ? [$course->subject, $course->classSection->gradeLevel] : null;
$grade      = $course->classSection->gradeLevel;
$plannedIds = $errors->any() ? array_map('intval', old('planned', [])) : ($plan?->topics->modelKeys() ?? []);
$coveredIds = $errors->any() ? array_map('intval', old('covered', [])) : $covered->keys()->all();
$monday     = today()->startOfWeek(\Illuminate\Support\Carbon::MONDAY);
$weekLink   = 'px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm font-bold hover:border-primary hover:text-primary';
@endphp
<div class="space-y-6">
    <div class="flex items-center justify-between gap-4 flex-wrap">
        <div class="flex items-center gap-4">
            <a href="{{ route('teaching-plan') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back to the teaching plan">
                <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
            </a>
            <div>
                <h2 class="text-xl font-black text-slate-900">{{ $course->subject->name }}, {{ $grade?->name }} {{ $course->classSection->name }}</h2>
                <p class="text-sm text-slate-500">Week of {{ $week->format('d M Y') }}{{ $week->eq($monday) ? ' (this week)' : '' }}, {{ $course->teacher->name }}</p>
            </div>
        </div>
        <div class="flex gap-2 flex-wrap">
            @if($lessons)<a href="{{ route('lesson-plans', $lessons) }}" class="{{ $weekLink }}">AI Lessons</a>@endif
            @if($previous->lt($week))<a href="{{ route('teaching-plan.show', ['course' => $course, 'week' => $previous->toDateString()]) }}" class="{{ $weekLink }}">Previous Week</a>@endif
            @if($next->gt($week))<a href="{{ route('teaching-plan.show', ['course' => $course, 'week' => $next->toDateString()]) }}" class="{{ $weekLink }}">Next Week</a>@endif
        </div>
    </div>

    @if($errors->any())<p class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700">Nothing was saved. {{ $errors->first() }}</p>@endif

    <form method="POST" action="{{ route('teaching-plan.update', $course) }}">
        @csrf @method('PUT')
        <input type="hidden" name="week" value="{{ $week->toDateString() }}">
        <fieldset class="grid lg:grid-cols-3 gap-6 items-start" @disabled(!$canEdit)>
            <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 border-b border-slate-200 text-xs font-bold text-slate-500 uppercase text-left">
                        <tr><th class="px-4 py-3">Topic</th><th class="px-3 py-3 text-center">This week</th><th class="px-3 py-3 text-center">Covered</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($topics as $topic)
                        @php
                        $other = ($weeks[$topic->id] ?? collect())->reject(fn ($date) => $date->isSameDay($week));
                        $late  = !$covered->has($topic->id) && ($weeks[$topic->id] ?? collect())->contains(fn ($date) => $date->lt($monday));
                        @endphp
                        <tr>
                            <td class="px-4 py-3">
                                @if($topic->chapter)<span class="block text-xs text-slate-500">{{ $topic->chapter }}</span>@endif
                                <span class="font-bold text-slate-900">{{ $topic->title }}</span>
                                @if($other->isNotEmpty())<span class="block text-xs text-slate-500">Planned for {{ $other->map->format('d M')->implode(', ') }}</span>@endif
                                @if($lessons)<a href="{{ route('lesson-plans', [...$lessons, 'syllabus_topic_id' => $topic->id]) }}" class="block text-xs text-primary font-bold hover:underline">Write lesson with AI</a>@endif
                                @if($late)<span class="block text-xs font-bold text-red-600">Not covered in time</span>@endif
                            </td>
                            <td class="px-3 py-3 text-center"><input type="checkbox" name="planned[]" value="{{ $topic->id }}" aria-label="Plan {{ $topic->title }} this week" @checked(in_array($topic->id, $plannedIds, true)) class="size-5 rounded border-slate-300 text-primary focus:ring-primary"></td>
                            <td class="px-3 py-3 text-center">
                                <input type="checkbox" name="covered[]" value="{{ $topic->id }}" aria-label="{{ $topic->title }} is covered" @checked(in_array($topic->id, $coveredIds, true)) class="size-5 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                                @if($covered->has($topic->id))<span class="block text-[11px] text-slate-500">{{ $covered[$topic->id]->covered_on->format('d M') }}</span>@endif
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="3" class="px-4 py-8 text-center text-slate-500">
                            @if($grade) No syllabus yet. <a href="{{ route('teaching-plan.syllabus', [$course->subject, $grade]) }}" class="text-primary font-bold">Add its topics</a> first.
                            @else This class section has no grade level, so it has no syllabus.
                            @endif
                        </td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
                <div>
                    <label for="notes" class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Notes for this week</label>
                    <textarea id="notes" name="notes" rows="9" maxlength="5000" placeholder="{{ $canEdit ? 'Goals, activities, books and what to prepare' : '' }}" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">{{ old('notes', $plan?->notes) }}</textarea>
                </div>
                @if($canEdit)
                <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Save Plan</button>
                @endif
                <p class="text-xs text-slate-500">{{ $canEdit ? 'Only you and the school office can see this plan.' : 'Only the teacher of this course can change its plan.' }}</p>
            </div>
        </fieldset>
    </form>
</div>
@endsection
