@extends('layouts.guest')
@section('title', 'Application Submitted')

@section('content')
<div class="text-center space-y-6">
    {{-- Success icon --}}
    <div class="size-24 bg-emerald-100 rounded-full flex items-center justify-center mx-auto">
        <span class="material-symbols-outlined text-emerald-600" style="font-size:48px">check_circle</span>
    </div>

    <div>
        <h1 class="text-2xl font-black text-slate-900">Application Submitted!</h1>
        <p class="text-sm text-slate-500 mt-2">Your admission application has been received successfully.</p>
    </div>

    {{-- Reference number --}}
    @if($admission ?? null)
    <div class="bg-primary/5 border border-primary/20 rounded-2xl p-5">
        <p class="text-xs font-bold text-slate-500 uppercase tracking-wider mb-1">Application Reference</p>
        <p class="text-3xl font-black text-primary tracking-widest">{{ $admission->application_number }}</p>
        <p class="text-xs text-slate-500 mt-2">Please save this number for future reference.</p>
    </div>
    @endif

    <div class="bg-slate-50 border border-slate-200 rounded-xl p-4 text-left space-y-2">
        <div class="flex items-center gap-2 text-sm font-semibold text-slate-900">
            <span class="material-symbols-outlined text-emerald-500" style="font-size:16px">check_circle</span>
            Application received & queued for review
        </div>
        <div class="flex items-center gap-2 text-sm font-semibold text-slate-900">
            <span class="material-symbols-outlined text-emerald-500" style="font-size:16px">check_circle</span>
            Confirmation sent to your email
        </div>
        <div class="flex items-center gap-2 text-sm text-slate-500">
            <span class="material-symbols-outlined text-slate-300" style="font-size:16px">radio_button_unchecked</span>
            Admin review (2–5 business days)
        </div>
        <div class="flex items-center gap-2 text-sm text-slate-500">
            <span class="material-symbols-outlined text-slate-300" style="font-size:16px">radio_button_unchecked</span>
            Decision notification via email
        </div>
    </div>

    <a href="{{ route('login') }}"
       class="block w-full bg-primary text-white rounded-xl py-3.5 font-bold text-sm shadow-lg shadow-primary/30 hover:bg-primary-light transition-colors text-center">
        Login to Portal
    </a>
</div>
@endsection
