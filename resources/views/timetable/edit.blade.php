@extends('layouts.app')
@section('title', 'Timetable')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between gap-4 flex-wrap">
        <div>
            <h2 class="text-xl font-black text-slate-900">Timetable</h2>
            <p class="text-sm text-slate-500">{{ $semester?->name }}</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <select aria-label="Open a teacher's timetable" onchange="if (this.value) location.href = this.value" class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm">
                <option value="">See a teacher's week</option>
                @foreach($teachers as $teacher)<option value="{{ route('admin.timetable.teacher', $teacher) }}">{{ $teacher->name }}</option>@endforeach
            </select>
            <a href="{{ route('admin.timetable.periods') }}" class="px-5 py-2.5 bg-white border border-slate-200 rounded-xl text-sm font-bold hover:border-primary hover:text-primary">Periods and Days</a>
        </div>
    </div>

    <div class="flex gap-2 flex-wrap">
        @foreach($sections as $option)
        <a href="{{ route('admin.timetable', ['section' => $option->id]) }}"
           class="px-4 py-2 rounded-xl text-sm font-bold {{ $option->is($section) ? 'bg-primary text-white' : 'bg-white border border-slate-200 text-slate-600 hover:border-primary' }}">{{ $option->gradeLevel?->name }} {{ $option->name }}</a>
        @endforeach
    </div>

    @if($errors->any())
    <ul class="bg-red-50 border border-red-200 rounded-xl p-4 text-sm text-red-700 space-y-1">
        <li class="font-bold">Nothing was saved.</li>
        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
    </ul>
    @endif

    @if(!$section)
    <p class="bg-white rounded-xl border border-slate-200 p-8 text-center text-slate-500">Add a class section and a current semester first.</p>
    @elseif($courses->isEmpty())
    <p class="bg-white rounded-xl border border-slate-200 p-8 text-center text-slate-500">This class has no courses in {{ $semester->name }}. <a href="{{ route('admin.courses') }}" class="text-primary font-bold">Add courses</a> first.</p>
    @elseif($periods->isEmpty())
    <p class="bg-white rounded-xl border border-slate-200 p-8 text-center text-slate-500">This campus has no periods. <a href="{{ route('admin.timetable.periods') }}" class="text-primary font-bold">Add periods</a> first.</p>
    @else
    <form method="POST" action="{{ route('admin.timetable.update', $section) }}" class="space-y-4">
        @csrf @method('PUT')
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200 text-xs font-bold text-slate-500 uppercase text-left">
                    <tr><th class="px-4 py-3">Period</th>@foreach($days as $name)<th class="px-2 py-3">{{ $name }}</th>@endforeach</tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($periods as $period)
                    <tr class="{{ $period->is_break ? 'bg-slate-50' : '' }}">
                        <td class="px-4 py-3 whitespace-nowrap"><strong class="text-slate-900">{{ $period->name }}</strong><span class="block text-xs text-slate-500">{{ $period->starts_at }} to {{ $period->ends_at }}</span></td>
                        @if($period->is_break)
                        <td colspan="{{ count($days) }}"></td>
                        @else
                        @foreach($days as $day => $name)
                        @php $lesson = $lessons["{$day}.{$period->id}"] ?? null; $field = "week[{$day}][{$period->id}]"; $old = "week.{$day}.{$period->id}"; @endphp
                        <td class="px-2 py-3">
                            <select name="{{ $field }}[course_id]" aria-label="{{ $name }} {{ $period->name }}" class="w-36 bg-slate-50 border border-slate-200 rounded-lg px-2 py-1.5 text-xs">
                                <option value="">Free</option>
                                @foreach($courses as $course)<option value="{{ $course->id }}" @selected((int) old("{$old}.course_id", $lesson?->course_id) === $course->id)>{{ $course->subject->name }} ({{ $course->teacher->name }})</option>@endforeach
                            </select>
                            <input type="text" name="{{ $field }}[room]" maxlength="50" placeholder="Room" aria-label="Room, {{ $name }} {{ $period->name }}" value="{{ old("{$old}.room", $lesson?->room) }}" class="mt-1 w-36 bg-slate-50 border border-slate-200 rounded-lg px-2 py-1.5 text-xs">
                        </td>
                        @endforeach
                        @endif
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="flex items-center justify-between gap-4 flex-wrap">
            <p class="text-xs text-slate-500">An empty room means the course's usual room. A teacher or room that is already busy is refused.</p>
            <button type="submit" class="px-6 py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Save Timetable</button>
        </div>
    </form>
    @endif
</div>
@endsection
