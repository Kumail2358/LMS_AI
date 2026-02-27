@extends('layouts.app')
@section('title', 'My Profile')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <h2 class="text-xl font-black text-slate-900">My Profile</h2>

    {{-- Profile Info --}}
    <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
        <h3 class="font-bold text-slate-900 mb-5 flex items-center gap-2">
            <span class="material-symbols-outlined text-primary" style="font-size:20px">manage_accounts</span>
            Profile Information
        </h3>
        <form method="POST" action="{{ route('profile.update') }}" class="space-y-5">
            @csrf @method('PUT')

            <div class="flex items-center gap-5 pb-5 border-b border-slate-100">
                <div class="size-16 rounded-full bg-primary flex items-center justify-center text-white text-2xl font-black flex-shrink-0">
                    {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                </div>
                <div>
                    <p class="font-bold text-slate-900">{{ auth()->user()->name }}</p>
                    <p class="text-sm text-slate-500">{{ auth()->user()->email }}</p>
                    <span class="inline-block mt-1 text-xs font-bold px-2.5 py-0.5 rounded-full border bg-primary/10 text-primary border-primary/20">
                        {{ auth()->user()->role?->name ?? 'User' }}
                    </span>
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Full Name *</label>
                <input type="text" name="name" value="{{ old('name', auth()->user()->name) }}"
                       class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none @error('name') border-red-400 @enderror"
                       required>
                @error('name')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Email Address *</label>
                <input type="email" name="email" value="{{ old('email', auth()->user()->email) }}"
                       class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none @error('email') border-red-400 @enderror"
                       required>
                @error('email')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Phone</label>
                <input type="tel" name="phone" value="{{ old('phone', auth()->user()->phone) }}"
                       class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
            </div>

            <div class="flex justify-end">
                <button type="submit" class="px-8 py-3 bg-primary text-white rounded-xl font-bold shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity flex items-center gap-2">
                    <span class="material-symbols-outlined" style="font-size:18px">save</span> Save Changes
                </button>
            </div>
        </form>
    </div>

    {{-- Change Password --}}
    <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm">
        <h3 class="font-bold text-slate-900 mb-5 flex items-center gap-2">
            <span class="material-symbols-outlined text-primary" style="font-size:20px">lock</span>
            Change Password
        </h3>
        <form method="POST" action="{{ route('profile.password') }}" class="space-y-5">
            @csrf @method('PUT')

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Current Password *</label>
                <input type="password" name="current_password"
                       class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none @error('current_password') border-red-400 @enderror"
                       required>
                @error('current_password')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">New Password *</label>
                <input type="password" name="password"
                       class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none @error('password') border-red-400 @enderror"
                       required minlength="8">
                @error('password')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Confirm New Password *</label>
                <input type="password" name="password_confirmation"
                       class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none"
                       required minlength="8">
            </div>

            <div class="flex justify-end">
                <button type="submit" class="px-8 py-3 bg-primary text-white rounded-xl font-bold shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity flex items-center gap-2">
                    <span class="material-symbols-outlined" style="font-size:18px">lock_reset</span> Update Password
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
