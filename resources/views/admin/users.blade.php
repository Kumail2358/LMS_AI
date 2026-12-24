@extends('layouts.app')
@section('title', 'User Management')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h2 class="text-xl font-black text-slate-900">Users</h2>
            <p class="text-sm text-slate-500">{{ $users->total() ?? $users->count() }} users in the system</p>
        </div>
        <a href="{{ route('admin.users.create') }}"
           class="flex items-center gap-2 px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">
            <span class="material-symbols-outlined" style="font-size:16px">person_add</span> Add User
        </a>
    </div>

    {{-- Filters --}}
    <form method="GET" class="flex flex-wrap gap-3 bg-white rounded-xl border border-slate-200 p-4">
        <input type="text" name="search" value="{{ request('search') }}"
               class="flex-1 min-w-40 bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-primary outline-none"
               placeholder="Search name or email...">
        <select name="role" class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 text-sm focus:ring-2 focus:ring-primary outline-none">
            <option value="">All Roles</option>
            @foreach($roles as $role)
            <option value="{{ $role->slug }}" {{ request('role')==$role->slug?'selected':'' }}>{{ $role->name }}</option>
            @endforeach
        </select>
        <button type="submit" class="px-6 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90 transition-opacity">Filter</button>
    </form>

    {{-- Table --}}
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-200">
                <tr>
                    <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase">Name</th>
                    <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase hidden md:table-cell">Email</th>
                    <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase">Role</th>
                    <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase hidden md:table-cell">Status</th>
                    <th class="text-left px-5 py-3.5 text-xs font-bold text-slate-500 uppercase hidden md:table-cell">Joined</th>
                    <th class="px-5 py-3.5"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($users as $user)
                @php
                $roleBadge = ['admin'=>'bg-red-50 text-red-700 border-red-200','teacher'=>'bg-blue-50 text-blue-700 border-blue-200','student'=>'bg-green-50 text-green-700 border-green-200','parent'=>'bg-violet-50 text-violet-700 border-violet-200'][$user->role?->slug ?? ''] ?? 'bg-slate-100 text-slate-700 border-slate-200';
                @endphp
                <tr class="hover:bg-slate-50 transition-colors {{ !$user->is_active ? 'opacity-60' : '' }}">
                    <td class="px-5 py-4">
                        <div class="flex items-center gap-3">
                            <div class="size-9 rounded-full bg-primary flex items-center justify-center text-white text-xs font-bold flex-shrink-0">
                                {{ strtoupper(substr($user->name, 0, 1)) }}
                            </div>
                            <p class="font-bold text-slate-900">{{ $user->name }}</p>
                        </div>
                    </td>
                    <td class="px-5 py-4 text-slate-600 hidden md:table-cell">{{ $user->email }}</td>
                    <td class="px-5 py-4">
                        <span class="px-2.5 py-1 rounded-full text-xs font-bold border {{ $roleBadge }}">{{ $user->role?->name ?? 'N/A' }}</span>
                        @if($campus = $user->student?->campus ?? $user->campus)
                        <span class="block text-xs text-slate-500 mt-1">{{ $campus->name }}</span>
                        @endif
                    </td>
                    <td class="px-5 py-4 hidden md:table-cell">
                        @if($user->is_active)
                        <span class="text-xs font-bold text-emerald-600">Active</span>
                        @else
                        <span class="text-xs font-bold text-red-600">Inactive</span>
                        @endif
                    </td>
                    <td class="px-5 py-4 text-slate-500 text-xs hidden md:table-cell">{{ $user->created_at->format('M d, Y') }}</td>
                    <td class="px-5 py-4">
                        <div class="flex items-center gap-1">
                            @if($user->student && auth()->user()->can('students.view'))
                            <a href="{{ route('records.show', $user->student) }}" title="Student record"
                               class="p-1.5 hover:bg-slate-100 rounded-lg text-slate-400 hover:text-primary transition-colors">
                                <span class="material-symbols-outlined" style="font-size:16px">folder_shared</span>
                            </a>
                            @endif
                            @if($user->is(auth()->user()) ? $user->isAdmin() : auth()->user()->canAssign($user->role))
                            <a href="{{ route('admin.users.edit', $user) }}" title="Edit"
                               class="p-1.5 hover:bg-slate-100 rounded-lg text-slate-400 hover:text-primary transition-colors">
                                <span class="material-symbols-outlined" style="font-size:16px">edit</span>
                            </a>
                            <form method="POST" action="{{ route('admin.users.invite', $user) }}">
                                @csrf
                                <button type="submit" title="Send invitation"
                                        class="p-1.5 hover:bg-slate-100 rounded-lg text-slate-400 hover:text-primary transition-colors">
                                    <span class="material-symbols-outlined" style="font-size:16px">forward_to_inbox</span>
                                </button>
                            </form>
                            @if(!$user->is(auth()->user()))
                            <form method="POST" action="{{ route('admin.users.toggle', $user) }}">
                                @csrf @method('PATCH')
                                <button type="submit" title="{{ $user->is_active ? 'Deactivate' : 'Activate' }}"
                                        class="p-1.5 hover:bg-slate-100 rounded-lg text-slate-400 hover:text-{{ $user->is_active ? 'red' : 'emerald' }}-600 transition-colors">
                                    <span class="material-symbols-outlined" style="font-size:16px">{{ $user->is_active ? 'block' : 'check_circle' }}</span>
                                </button>
                            </form>
                            @endif
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="text-center py-12 text-slate-400">
                        <span class="material-symbols-outlined" style="font-size:36px">group</span>
                        <p class="mt-2">No users found.</p>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
        @if($users instanceof \Illuminate\Pagination\LengthAwarePaginator)
        <div class="px-5 py-4 border-t border-slate-100">
            {{ $users->withQueryString()->links() }}
        </div>
        @endif
    </div>
</div>
@endsection
