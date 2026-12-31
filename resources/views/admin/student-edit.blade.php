@extends('layouts.app')
@section('title', 'Edit Student')

@section('content')
<div class="space-y-6">
    <div>
        <a href="{{ route('admin.students') }}" class="text-xs text-primary font-bold hover:underline">Back to students</a>
        <h2 class="text-xl font-black text-slate-900 mt-1">{{ $student->name }}</h2>
    </div>

    <div class="grid lg:grid-cols-3 gap-6 items-start">
        <form method="POST" action="{{ route('admin.students.update', $student) }}" class="lg:col-span-2 bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-4">
            @csrf @method('PUT')
            <div class="grid sm:grid-cols-2 gap-4">
                <x-field name="name" label="Full name" :value="$student->user->name" required />
                <x-field name="student_id" label="Admission no" :value="$student->student_id" required />
                <x-field name="grade_level_id" label="Grade" placeholder="None" :options="$gradeLevels->pluck('name', 'id')" :value="$student->grade_level_id" />
                <x-field name="status" label="Status" :options="\App\Http\Controllers\Admin\StudentProfileController::STATUSES" :value="$student->status ?? 'active'" required />
                <x-field name="date_of_birth" label="Date of birth" type="date" :value="$student->user->date_of_birth?->format('Y-m-d')" />
                <x-field name="admission_date" label="Admission date" type="date" :value="$student->admission_date?->format('Y-m-d')" />
                <x-field name="gender" label="Gender" placeholder="Not set" :options="['male' => 'Male', 'female' => 'Female', 'other' => 'Other']" :value="$student->user->gender" />
                <x-field name="b_form_number" label="B-Form no" :value="$student->b_form_number" />
                <x-field name="email" label="Email" type="email" :value="$student->user->email" placeholder="Needed to sign in" />
                <x-field name="phone" label="Phone" type="tel" :value="$student->user->phone" />
                <x-field name="nationality" label="Nationality" :value="$student->user->nationality" />
                <x-field name="blood_group" label="Blood group" placeholder="Not set" :options="array_combine($groups = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], $groups)" :value="$student->blood_group" />
            </div>
            <x-field name="address" label="Address" :value="$student->user->address" />
            <x-field name="medical_notes" label="Medical notes" :value="$student->medical_notes" />
            <p class="text-xs text-slate-500">Withdrawn students and alumni leave their class section.</p>
            <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">Save</button>
        </form>

        <div class="space-y-6">
            <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                <h3 class="font-bold text-slate-900 mb-3">Parents</h3>
                @forelse($student->guardians as $guardian)
                <div class="flex items-start gap-3 py-2 border-b border-slate-50">
                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-bold text-slate-900">{{ $guardian->name }}</p>
                        <p class="text-xs text-slate-500 break-words">{{ collect([ucfirst((string) $guardian->relation), $guardian->cnic ? "CNIC {$guardian->cnic}" : null, $guardian->user->phone, $guardian->user->email])->filter()->implode(' • ') }}</p>
                    </div>
                    <form method="POST" action="{{ route('admin.students.guardians.destroy', [$student, $guardian]) }}">
                        @csrf @method('DELETE')
                        <button type="submit" class="text-xs text-red-600 font-bold hover:underline">Remove</button>
                    </form>
                </div>
                @empty
                <p class="text-sm text-slate-400">No parents linked yet.</p>
                @endforelse

                <form method="POST" action="{{ route('admin.students.guardians.store', $student) }}" class="space-y-3 mt-4">
                    @csrf
                    <x-field name="guardian_name" label="Add a parent" placeholder="Full name" required />
                    <x-field name="guardian_relation" label="Relation" :options="['father' => 'Father', 'mother' => 'Mother', 'guardian' => 'Guardian']" />
                    <x-field name="guardian_phone" label="Phone" type="tel" placeholder="0300 1234567" />
                    <x-field name="guardian_email" label="Email" type="email" placeholder="Needed to sign in" />
                    <p class="text-xs text-slate-500">If the school already has a parent with this email or phone, that parent is linked. This is how brothers and sisters are joined.</p>
                    <button type="submit" class="w-full py-2.5 border border-primary text-primary rounded-xl font-bold text-sm hover:bg-primary/5 transition-colors">Add Parent</button>
                </form>
            </div>

            <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
                <h3 class="font-bold text-slate-900 mb-3">Brothers and Sisters</h3>
                @forelse($siblings as $sibling)
                <p class="text-sm py-1">
                    @if($sibling->isInScopeOf(auth()->user()))
                    <a href="{{ route('admin.students.edit', $sibling) }}" class="text-primary font-bold hover:underline">{{ $sibling->name }}</a>
                    @else
                    <span class="font-bold text-slate-900">{{ $sibling->name }}</span>
                    @endif
                    <span class="text-xs text-slate-500">{{ $sibling->gradeLevel?->name }}</span>
                </p>
                @empty
                <p class="text-sm text-slate-400">None at this school.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
