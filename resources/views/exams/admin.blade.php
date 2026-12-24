@extends('layouts.app')
@section('title', 'Exams')

@section('content')
<div class="space-y-6">
    <h2 class="text-xl font-black text-slate-900">Exams</h2>
    @error('exam')<p class="text-red-500 text-sm">{{ $message }}</p>@enderror

    <div class="grid md:grid-cols-3 gap-6 items-start">
        <div class="md:col-span-2 bg-white rounded-xl border border-slate-200 shadow-sm divide-y divide-slate-100">
            @forelse($exams as $exam)
            <div class="px-5 py-4 flex items-center gap-4 flex-wrap">
                <div class="flex-1">
                    <a href="{{ route('admin.exams.show', $exam) }}" class="font-bold text-slate-900 hover:text-primary">{{ $exam->name }}</a>
                    <p class="text-xs text-slate-500">{{ $exam->academicYear->name }}, {{ $exam->papers_count }} paper(s). {{ $exam->results_published_at ? 'Results published' : ($exam->date_sheet_published_at ? 'Date sheet published' : 'Not published') }}</p>
                </div>
                <a href="{{ route('admin.exams.show', $exam) }}" class="text-xs text-primary font-bold hover:underline">Open</a>
                <form method="POST" action="{{ route('admin.exams.destroy', $exam) }}" onsubmit="return confirm('Delete this exam and its papers?')">
                    @csrf @method('DELETE')
                    <button type="submit" class="text-xs text-red-600 font-bold hover:underline">Delete</button>
                </form>
            </div>
            @empty
            <p class="text-sm text-slate-400 text-center py-10">No exams yet.</p>
            @endforelse
        </div>

        <div class="space-y-6">
            <form method="POST" action="{{ route('admin.exams.store') }}" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
                @csrf
                <h3 class="font-bold text-slate-900">Add Exam</h3>
                <x-field name="name" label="Name" placeholder="First Term" required />
                <x-field name="academic_year_id" label="Academic year" :options="$years->pluck('name', 'id')" :value="$years->firstWhere('is_current', true)?->id" required />
                <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Add Exam</button>
            </form>

            <form method="POST" action="{{ route('admin.exams.scale') }}" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-3">
                @csrf @method('PUT')
                <h3 class="font-bold text-slate-900">Grading Scale</h3>
                <p class="text-xs text-slate-500">Each grade and the lowest percentage that earns it. Changing it also changes report cards already published.</p>
                @foreach(array_pad($scale, count($scale) + 2, ['grade' => '', 'min' => '']) as $i => $row)
                <div class="flex gap-2">
                    <input type="text" name="scale[{{ $i }}][grade]" aria-label="Grade {{ $i + 1 }}" maxlength="5" value="{{ old("scale.$i.grade", $row['grade']) }}" class="w-20 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm">
                    <input type="number" name="scale[{{ $i }}][min]" aria-label="Lowest percentage for grade {{ $i + 1 }}" min="0" max="100" step="0.01" value="{{ old("scale.$i.min", $row['min']) }}" class="flex-1 min-w-0 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm">
                </div>
                @endforeach
                @if($errors->has('scale') || $errors->has('scale.*'))<p class="text-red-500 text-xs">{{ $errors->first('scale') ?: $errors->first('scale.*') }}</p>@endif
                <button type="submit" class="w-full py-2.5 border border-primary text-primary rounded-xl font-bold text-sm hover:bg-primary/5">Save Scale</button>
            </form>
        </div>
    </div>
</div>
@endsection
