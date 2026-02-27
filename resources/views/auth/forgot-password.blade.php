@extends('layouts.guest')
@section('title', 'Forgot Password')

@section('content')
<div class="text-center mb-8">
    <div class="size-14 rounded-2xl bg-primary/10 flex items-center justify-center mx-auto mb-4">
        <span class="material-symbols-outlined text-primary" style="font-size:28px">lock_reset</span>
    </div>
    <h1 class="text-2xl font-black text-slate-900">Forgot Password?</h1>
    <p class="text-sm text-slate-500 mt-2 max-w-xs mx-auto">
        No worries. Enter your registered email and we'll send you password reset instructions.
    </p>
</div>

@if(session('status'))
<div class="flex items-center gap-3 bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm rounded-xl px-4 py-3 mb-6">
    <span class="material-symbols-outlined text-emerald-600" style="font-size:18px">check_circle</span>
    {{ session('status') }}
</div>
@endif

<form method="POST" action="{{ route('password.email') }}" class="space-y-5">
    @csrf

    <div>
        <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Email Address</label>
        <input type="email" name="email" value="{{ old('email') }}" autofocus
               class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3.5 text-sm focus:ring-2 focus:ring-primary outline-none @error('email') border-red-400 @enderror"
               placeholder="you@school.edu" required>
        @error('email')
        <p class="text-red-500 text-xs mt-1.5 flex items-center gap-1">
            <span class="material-symbols-outlined" style="font-size:14px">error</span>{{ $message }}
        </p>
        @enderror
    </div>

    <button type="submit"
            class="w-full py-3.5 bg-primary text-white rounded-xl font-bold shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity flex items-center justify-center gap-2">
        <span class="material-symbols-outlined" style="font-size:18px">send</span>
        Send Reset Link
    </button>
</form>

<div class="text-center mt-6">
    <a href="{{ route('login') }}" class="text-sm text-primary font-bold hover:underline flex items-center justify-center gap-1">
        <span class="material-symbols-outlined" style="font-size:16px">arrow_back</span> Back to Login
    </a>
</div>
@endsection
