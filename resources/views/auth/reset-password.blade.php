@extends('layouts.guest')
@section('title', $invite ? 'Set Up Your Account' : 'Reset Password')

@section('content')
<div class="space-y-6">
    <div class="text-center">
        <h1 class="text-2xl font-black text-slate-900">{{ $invite ? 'Welcome to OmniEdu' : 'Reset Password' }}</h1>
        <p class="text-sm text-slate-500 mt-2">Choose a password with at least 8 characters.</p>
    </div>

    <form method="POST" action="{{ $invite ? route('invitation.store') : route('password.update') }}" class="space-y-5">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-field name="email" label="Email" type="email" :value="$email" required />
        <x-field name="password" label="New password" type="password" minlength="8" autocomplete="new-password" required />
        <x-field name="password_confirmation" label="Confirm password" type="password" minlength="8" autocomplete="new-password" required />
        <button type="submit" class="w-full py-3.5 bg-primary text-white rounded-xl font-bold hover:opacity-90">Save Password</button>
    </form>
</div>
@endsection
