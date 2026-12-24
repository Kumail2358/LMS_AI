@extends('layouts.app')
@section('title', 'New Certificate')

@section('content')
<div class="max-w-3xl mx-auto space-y-6">
    <div>
        <a href="{{ route('admin.certificates') }}" class="text-xs text-primary font-bold hover:underline">Back to certificates</a>
        <h2 class="text-xl font-black text-slate-900 mt-1">{{ $template->title }}</h2>
        <p class="text-sm text-slate-500">{{ collect([$student->name, $student->student_id, $student->gradeLevel?->name, ucfirst($student->status)])->filter()->implode(' • ') }}</p>
    </div>

    @if($owesFees)
    <p class="bg-amber-50 border border-amber-200 text-amber-700 rounded-xl px-4 py-3 text-sm">This student has unpaid fees.</p>
    @endif

    <form method="POST" action="{{ route('admin.certificates.store', [$student, $template]) }}" class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-4">
        @csrf
        <div>
            <label for="field-body" class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Wording *</label>
            <textarea id="field-body" name="body" rows="14" maxlength="5000" required class="w-full bg-slate-50 border {{ $errors->has('body') ? 'border-red-400' : 'border-slate-200' }} rounded-xl px-4 py-3 text-sm leading-relaxed focus:ring-2 focus:ring-primary outline-none">{{ old('body', $template->textFor($student)) }}</textarea>
            @error('body')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            <p class="text-xs text-slate-500 mt-1">Replace everything in [square brackets]. The wording cannot be changed after the certificate is issued.</p>
        </div>
        <x-field name="issued_on" label="Date of issue" type="date" :value="today()->toDateString()" :max="today()->toDateString()" required />
        <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Issue Certificate</button>
    </form>
</div>
@endsection
