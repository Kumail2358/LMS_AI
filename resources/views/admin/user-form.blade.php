@extends('layouts.app')
@section('title', 'Create User')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('admin.users') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <h2 class="text-xl font-black text-slate-900">Create New User</h2>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
        <form method="POST" action="{{ route('admin.users.store') }}" class="space-y-5">
            @csrf

            <div class="grid grid-cols-2 gap-4">
                <div class="col-span-2">
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Full Name *</label>
                    <input type="text" name="name" value="{{ old('name') }}"
                           class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none @error('name') border-red-400 @enderror"
                           required>
                    @error('name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Email <span id="email-star">*</span></label>
                    <input type="email" name="email" id="email-field" value="{{ old('email') }}"
                           class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none @error('email') border-red-400 @enderror"
                           required>
                    @error('email')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Role *</label>
                    <select name="role_id" id="role-select" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none @error('role_id') border-red-400 @enderror">
                        <option value="">Select role...</option>
                        @foreach($roles as $role)
                        <option value="{{ $role->id }}" data-role="{{ $role->slug }}" @if($role->isOffice() && !$role->grantedPermissions()) data-email-optional @endif {{ old('role_id') == $role->id ? 'selected' : '' }}>{{ $role->name }}</option>
                        @endforeach
                    </select>
                    @error('role_id')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Password</label>
                    <input type="password" name="password"
                           class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none @error('password') border-red-400 @enderror"
                           minlength="8">
                    @error('password')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Confirm Password</label>
                    <input type="password" name="password_confirmation"
                           class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none"
                           minlength="8">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Phone</label>
                    <input type="tel" name="phone" value="{{ old('phone') }}"
                           class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
                </div>
            </div>

            <p class="text-xs text-slate-500">Leave the password empty to email the person a link where they choose their own.</p>

            @if($campuses->count() > 1)
            <x-field name="campus_id" label="Campus" placeholder="All campuses" :options="$campuses->pluck('name', 'id')" />
            <p class="text-xs text-slate-500">Staff see only their own campus. Admins always see every campus. A student without a campus goes to {{ $campuses->first()->name }}.</p>
            @endif

            <div data-for="teacher" class="grid grid-cols-2 gap-4">
                <x-field name="department_id" label="Department" placeholder="None" :options="$departments->pluck('name', 'id')" />
                <x-field name="employee_id" label="Employee ID" placeholder="Created for you if empty" />
                <x-field name="qualification" label="Qualification" />
                <x-field name="employment_type" label="Employment" :options="['full_time' => 'Full time', 'part_time' => 'Part time', 'contract' => 'Contract']" />
            </div>

            <div data-for="student">
                <x-field name="grade_level_id" label="Grade level" placeholder="Choose a grade" :options="$gradeLevels->pluck('name', 'id')" />
            </div>

            <div data-for="parent" class="space-y-4">
                <x-field name="relation" label="Relation" :options="['father' => 'Father', 'mother' => 'Mother', 'guardian' => 'Guardian']" />
                <div>
                    <p class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Children</p>
                    <x-student-picker :students="$students" />
                </div>
            </div>

            <div class="flex items-center gap-3">
                <input type="checkbox" name="is_active" id="is_active" value="1" checked
                       class="rounded border-slate-300 text-primary focus:ring-primary">
                <label for="is_active" class="text-sm font-medium text-slate-700">Account Active</label>
            </div>

            <div class="flex justify-end gap-3">
                <a href="{{ route('admin.users') }}" class="px-6 py-3 border border-slate-200 text-slate-600 rounded-xl font-bold text-sm hover:bg-slate-50 transition-colors">
                    Cancel
                </a>
                <button type="submit" class="px-8 py-3 bg-primary text-white rounded-xl font-bold shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity flex items-center gap-2">
                    <span class="material-symbols-outlined" style="font-size:18px">person_add</span> Create User
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Only show, and only send, the fields that belong to the chosen role.
const roleSelect = document.getElementById('role-select');
function showRoleFields() {
    const role = roleSelect.selectedOptions[0]?.dataset.role;
    const emailOptional = 'emailOptional' in (roleSelect.selectedOptions[0]?.dataset ?? {});
    document.getElementById('email-field').required = !emailOptional;
    document.getElementById('email-star').classList.toggle('hidden', emailOptional);
    document.querySelectorAll('[data-for]').forEach(group => {
        const active = group.dataset.for === role;
        group.classList.toggle('hidden', !active);
        group.querySelectorAll('input, select').forEach(field => field.disabled = !active);
    });
}
roleSelect.addEventListener('change', showRoleFields);
showRoleFields();
</script>
@endsection
