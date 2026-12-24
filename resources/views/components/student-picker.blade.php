{{-- Checkbox list of students that sends student_ids[]. Each row carries its grade for filtering. --}}
@props(['students'])
<div {{ $attributes->class('max-h-64 overflow-y-auto border border-slate-200 rounded-xl divide-y divide-slate-100') }}>
    @forelse($students as $student)
    <label class="flex items-center gap-3 px-4 py-2.5 cursor-pointer hover:bg-slate-50" data-student-grade="{{ $student->grade_level_id }}">
        <input type="checkbox" name="student_ids[]" value="{{ $student->id }}" @checked(in_array($student->id, old('student_ids', [])))
               class="rounded border-slate-300 text-primary focus:ring-primary">
        <span class="text-sm text-slate-900">{{ $student->user->name }}</span>
        <span class="ml-auto text-xs text-slate-500">{{ $student->student_id }}{{ $student->gradeLevel ? ' • '.$student->gradeLevel->name : '' }}</span>
    </label>
    @empty
    <p class="text-sm text-slate-400 text-center py-6">No students to choose from.</p>
    @endforelse
</div>
@error('student_ids')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
