@extends('layouts.app')
@section('title', 'Student Record — ' . $student->user->name)

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="flex items-center justify-between gap-4 flex-wrap">
        <div class="flex items-center gap-4">
            <div class="size-16 rounded-2xl bg-primary flex items-center justify-center text-white text-2xl font-black">
                {{ strtoupper(substr($student->user->name, 0, 1)) }}
            </div>
            <div>
                <h2 class="text-xl font-black text-slate-900">{{ $student->user->name }}</h2>
                <p class="text-sm text-slate-500">ID: {{ $student->student_id }} • {{ $student->gradeLevel?->name }}</p>
                <p class="text-xs text-slate-400">{{ $student->user->email }}</p>
            </div>
        </div>
        <div class="flex gap-2">
            @can('students.manage')
            <a href="{{ route('admin.students.edit', $student) }}"
               class="flex items-center gap-2 px-4 py-2.5 border border-slate-200 text-slate-700 rounded-xl text-sm font-bold hover:bg-slate-50 transition-colors">
                <span class="material-symbols-outlined" style="font-size:16px">edit</span> Edit
            </a>
            @endcan
            <a href="{{ route('records.print', $student) }}" target="_blank"
               class="flex items-center gap-2 px-4 py-2.5 bg-primary text-white rounded-xl text-sm font-bold shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">
                <span class="material-symbols-outlined" style="font-size:16px">print</span> Print
            </a>
        </div>
    </div>

    <div class="grid md:grid-cols-2 gap-6">
        {{-- Personal information --}}
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <h3 class="font-bold text-slate-900 pb-3 border-b border-slate-100 mb-4 flex items-center gap-2">
                <span class="material-symbols-outlined text-primary" style="font-size:18px">person</span>
                Personal Information
            </h3>
            @php
            $guardian = $student->guardians->sortByDesc('pivot.is_primary')->first();
            $fields = [
                'Date of Birth'     => $student->user->date_of_birth?->format('M d, Y') ?? '—',
                'Gender'            => ucfirst($student->user->gender ?? '—'),
                'Blood Group'       => $student->blood_group ?? '—',
                'Nationality'       => $student->user->nationality ?? '—',
                'Address'           => $student->user->address ?? '—',
                'Guardian'          => $guardian?->name ?? '—',
                'Emergency Phone'   => $guardian?->emergency_phone ?? $guardian?->user->phone ?? '—',
            ];
            @endphp
            @foreach($fields as $label => $value)
            <div class="flex justify-between py-2 border-b border-slate-50 last:border-b-0">
                <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">{{ $label }}</span>
                <span class="text-sm text-slate-900 font-medium text-right max-w-48">{{ $value }}</span>
            </div>
            @endforeach
        </div>

        {{-- Academic summary --}}
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <h3 class="font-bold text-slate-900 pb-3 border-b border-slate-100 mb-4 flex items-center gap-2">
                <span class="material-symbols-outlined text-primary" style="font-size:18px">school</span>
                Academic Summary
            </h3>
            @php
            $afields = [
                'Enrolled Since'     => ($student->admission_date ?? $student->created_at)->format('M d, Y'),
                'Grade Level'        => $student->gradeLevel?->name ?? '—',
                'Section'            => $classSection?->name ?? '—',
                'Overall GPA'        => $gpa !== null ? number_format($gpa, 2) : '—',
                'Class Rank'         => $currentRecord?->class_rank ?? '—',
                'Medical Notes'      => $student->medical_notes ?? 'None',
            ];
            @endphp
            @foreach($afields as $label => $value)
            <div class="flex justify-between py-2 border-b border-slate-50 last:border-b-0">
                <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">{{ $label }}</span>
                <span class="text-sm text-slate-900 font-medium text-right max-w-48">{{ $value }}</span>
            </div>
            @endforeach
        </div>

        {{-- Marks --}}
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <h3 class="font-bold text-slate-900 pb-3 border-b border-slate-100 mb-4">Marks</h3>
            @forelse($gradesHistory as $semesterName => $grades)
            <p class="text-xs font-bold text-slate-500 uppercase mt-2 mb-1">{{ $semesterName }}</p>
            @foreach($grades as $grade)
            <div class="flex justify-between py-1.5 text-sm">
                <span class="text-slate-700">{{ $grade->course->subject->name }}</span>
                <span class="font-bold text-slate-900">{{ number_format($grade->marks, 1) }}% ({{ $grade->letter_grade }})</span>
            </div>
            @endforeach
            @empty
            <p class="text-sm text-slate-400 text-center py-3">No marks recorded.</p>
            @endforelse
        </div>

        <x-daily-attendance :student="$student" />

        {{-- Attendance by subject --}}
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <h3 class="font-bold text-slate-900 pb-3 border-b border-slate-100 mb-4">Attendance by Subject This Semester</h3>
            @forelse($attendanceSummary as $row)
            <div class="flex justify-between py-1.5 text-sm">
                <span class="text-slate-700">{{ $row['course']->subject->name }}</span>
                <span class="font-bold text-slate-900">{{ $row['total'] ? $row['present'].' of '.$row['total'].' days ('.$row['rate'].'%)' : 'Not marked yet' }}</span>
            </div>
            @empty
            <p class="text-sm text-slate-400 text-center py-3">No courses this semester.</p>
            @endforelse
        </div>

        {{-- Disciplinary records --}}
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
                <h3 class="font-bold text-slate-900 flex items-center gap-2">
                    <span class="material-symbols-outlined text-primary" style="font-size:18px">gavel</span>
                    Disciplinary Records
                </h3>
                @if($canEdit)
                <button onclick="document.getElementById('discModal').classList.remove('hidden')"
                        class="text-xs text-primary font-bold hover:underline flex items-center gap-1">
                    <span class="material-symbols-outlined" style="font-size:12px">add</span> Add
                </button>
                @endif
            </div>
            @forelse($disciplinary as $dr)
            <div class="p-3 rounded-lg bg-red-50 border border-red-100 mb-2">
                <div class="flex justify-between text-xs mb-1">
                    <span class="font-bold text-red-700 capitalize">{{ str_replace('_',' ',$dr->type) }}</span>
                    <span class="text-red-500">{{ $dr->incident_date->format('M d, Y') }}</span>
                </div>
                <p class="text-sm text-red-800">{{ $dr->description }}</p>
            </div>
            @empty
            <p class="text-sm text-slate-400 text-center py-3">No disciplinary records.</p>
            @endforelse
        </div>

        {{-- Extracurricular --}}
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
                <h3 class="font-bold text-slate-900 flex items-center gap-2">
                    <span class="material-symbols-outlined text-primary" style="font-size:18px">sports</span>
                    Extracurricular Activities
                </h3>
                @if($canEdit)
                <button onclick="document.getElementById('extraModal').classList.remove('hidden')"
                        class="text-xs text-primary font-bold hover:underline flex items-center gap-1">
                    <span class="material-symbols-outlined" style="font-size:12px">add</span> Add
                </button>
                @endif
            </div>
            @forelse($extracurricular as $ea)
            <div class="flex items-center gap-3 p-3 rounded-lg border border-slate-100 mb-2">
                <div class="size-8 rounded-lg bg-primary/10 flex items-center justify-center">
                    <span class="material-symbols-outlined text-primary" style="font-size:15px">emoji_events</span>
                </div>
                <div>
                    <p class="text-sm font-bold text-slate-900">{{ $ea->activity_name }}</p>
                    <p class="text-xs text-slate-500">{{ ucfirst($ea->category) }} • {{ $ea->role ?? '' }} • {{ $ea->start_date->format('Y') }}</p>
                </div>
                @if($ea->achievement)
                <span class="ml-auto text-xs font-bold text-amber-600 bg-amber-50 px-2 py-0.5 rounded-full border border-amber-200">{{ $ea->achievement }}</span>
                @endif
            </div>
            @empty
            <p class="text-sm text-slate-400 text-center py-3">No extracurricular activities recorded.</p>
            @endforelse
        </div>
    </div>
</div>

@if($canEdit)
{{-- Add Disciplinary Modal --}}
<div id="discModal" class="hidden fixed inset-0 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-2xl w-full max-w-md p-6 shadow-2xl">
        <div class="flex justify-between mb-4">
            <h3 class="font-black text-slate-900">Add Disciplinary Record</h3>
            <button onclick="document.getElementById('discModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-700">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="{{ route('records.admin.disciplinary.store', $student) }}" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase">Type</label>
                <select name="type" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                    @foreach(['warning','suspension','detention','expulsion','other'] as $t)
                    <option value="{{ $t }}">{{ ucfirst($t) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase">Date</label>
                <input type="date" name="incident_date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase">Description</label>
                <textarea name="description" rows="3" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none resize-none" required></textarea>
            </div>
            <label class="flex items-center gap-2 cursor-pointer">
                <input type="checkbox" name="is_visible_to_parent" value="1" checked class="rounded border-slate-300 text-primary focus:ring-primary">
                <span class="text-sm text-slate-700">Show to the student and parents</span>
            </label>
            <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm">Save Record</button>
        </form>
    </div>
</div>

{{-- Add Extracurricular Modal --}}
<div id="extraModal" class="hidden fixed inset-0 bg-slate-900/50 backdrop-blur-sm flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-2xl w-full max-w-md p-6 shadow-2xl">
        <div class="flex justify-between mb-4">
            <h3 class="font-black text-slate-900">Add Extracurricular Activity</h3>
            <button onclick="document.getElementById('extraModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-700">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="{{ route('records.admin.extracurricular.store', $student) }}" class="space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase">Activity Name</label>
                <input type="text" name="activity_name" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none" required>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase">Category</label>
                    <select name="category" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                        @foreach(['sports','arts','music','academic','community','other'] as $c)
                        <option value="{{ $c }}">{{ ucfirst($c) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase">Start Date</label>
                    <input type="date" name="start_date" value="{{ today()->toDateString() }}" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                </div>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase">Role / Position</label>
                <input type="text" name="role" placeholder="e.g. Captain, Member" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase">Achievement (optional)</label>
                <input type="text" name="achievement" placeholder="e.g. Gold Medal" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
            </div>
            <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm">Save Activity</button>
        </form>
    </div>
</div>
@endif
@endsection
