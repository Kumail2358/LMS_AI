@extends('layouts.app')
@section('title', 'Roles')

@section('content')
<div class="space-y-6">
    <div>
        <h2 class="text-xl font-black text-slate-900">Office Roles</h2>
        <p class="text-sm text-slate-500">Admins can do everything. Teachers, students and parents have fixed access. Add a role here for anyone else in the office.</p>
    </div>

    <div class="grid md:grid-cols-2 gap-6 items-start">
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <h3 class="font-bold text-slate-900 mb-4">Add Role</h3>
            <form method="POST" action="{{ route('admin.roles.store') }}" class="space-y-4">
                @csrf
                <x-field name="name" label="Name" placeholder="e.g. Admissions Officer" required />
                <x-permission-picker />
                <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">Add Role</button>
            </form>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="bg-slate-50 border-b border-slate-200 px-5 py-3 text-xs font-bold text-slate-500 uppercase">All Office Roles ({{ $roles->count() }})</div>
            @forelse($roles as $role)
            <div class="flex items-start gap-3 px-5 py-4 border-b border-slate-50 last:border-b-0">
                <div class="flex-1">
                    <p class="font-bold text-slate-900">{{ $role->name }} <span class="text-xs font-medium text-slate-500">{{ $role->users_count }} {{ Str::plural('person', $role->users_count) }}</span></p>
                    <ul class="text-xs text-slate-500 mt-1 space-y-0.5">
                        @foreach($role->grantedPermissions() as $permission)
                        <li>{{ \App\Models\Role::PERMISSIONS[$permission] ?? $permission }}</li>
                        @endforeach
                    </ul>
                </div>
                <a href="{{ route('admin.roles.edit', $role) }}" class="text-xs text-primary font-bold hover:underline">Edit</a>
                @if($role->users_count === 0)
                <form method="POST" action="{{ route('admin.roles.destroy', $role) }}">
                    @csrf @method('DELETE')
                    <button type="submit" class="text-xs text-red-600 font-bold hover:underline">Delete</button>
                </form>
                @endif
            </div>
            @empty
            <p class="text-sm text-slate-400 text-center py-8">No office roles yet.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
