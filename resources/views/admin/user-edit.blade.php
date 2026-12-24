@extends('layouts.app')
@section('title', 'Edit User')

@section('content')
<div class="max-w-xl mx-auto space-y-6">
    <div>
        <a href="{{ route('admin.users') }}" class="text-xs text-primary font-bold hover:underline">Back to users</a>
        <h2 class="text-xl font-black text-slate-900 mt-1">{{ $user->name }}</h2>
        <p class="text-sm text-slate-500">{{ $user->role?->name ?? 'No role' }}</p>
    </div>
    <form method="POST" action="{{ route('admin.users.update', $user) }}" class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-4">
        @csrf @method('PUT')
        <x-field name="name" label="Full name" :value="$user->name" required />
        <x-field name="email" label="Email" type="email" :value="$user->email" :required="$user->isStaff() && $user->role->grantedPermissions() !== []" />
        <x-field name="phone" label="Phone" type="tel" :value="$user->phone" />
        @if($user->isOfficeStaff())
        <x-field name="role_id" label="Role" :options="$roles->pluck('name', 'id')" :value="$user->role_id" required />
        @endif
        @if($campuses->count() > 1 && $user->isStaff())
        <x-field name="campus_id" label="Campus" placeholder="All campuses" :options="$campuses->pluck('name', 'id')" :value="$user->campus_id" />
        <p class="text-xs text-slate-500">Staff see only their own campus. Admins always see every campus.</p>
        @elseif($campuses->count() > 1 && $user->student)
        <x-field name="campus_id" label="Campus" :options="$campuses->pluck('name', 'id')" :value="$user->student->campus_id" />
        <p class="text-xs text-slate-500">A student who changes campus leaves their class section. Add them to one at the new campus afterwards.</p>
        @endif
        <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">Save</button>
    </form>
</div>
@endsection
