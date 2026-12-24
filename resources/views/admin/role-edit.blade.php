@extends('layouts.app')
@section('title', 'Edit Role')

@section('content')
<div class="max-w-xl mx-auto space-y-6">
    <div>
        <a href="{{ route('admin.roles') }}" class="text-xs text-primary font-bold hover:underline">Back to roles</a>
        <h2 class="text-xl font-black text-slate-900 mt-1">{{ $role->name }}</h2>
        <p class="text-sm text-slate-500">Changes apply at once to everyone with this role.</p>
    </div>
    <form method="POST" action="{{ route('admin.roles.update', $role) }}" class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-4">
        @csrf @method('PUT')
        <x-field name="name" label="Name" :value="$role->name" required />
        <x-permission-picker :selected="$role->grantedPermissions()" />
        <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">Save Role</button>
    </form>
</div>
@endsection
