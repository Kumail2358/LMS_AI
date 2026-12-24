@extends('layouts.guest')
@section('title', 'Sign In')

@section('content')
<div class="bg-white rounded-2xl shadow-2xl overflow-hidden">
    {{-- Header hero --}}
    <div class="relative h-40 bg-primary flex items-end p-6 overflow-hidden">
        <div class="absolute -right-8 -top-8 size-32 bg-white/5 rounded-full"></div>
        <div class="absolute -left-6 bottom-0 size-20 bg-white/5 rounded-full"></div>
        <div class="relative z-10">
            <div class="flex items-center gap-2 mb-1">
                <div class="bg-white p-1.5 rounded-lg shadow-lg">
                    <span class="material-symbols-outlined text-primary" style="font-size:22px;font-variation-settings:'FILL' 1">school</span>
                </div>
                <h1 class="text-xl font-bold text-white tracking-tight">OmniEdu</h1>
            </div>
            <p class="text-white/80 text-xs font-medium uppercase tracking-widest">Unified Education Platform</p>
        </div>
    </div>

    {{-- Form --}}
    <div class="p-6 space-y-5">
        <div>
            <h2 class="text-xl font-bold text-slate-900">Welcome Back</h2>
            <p class="text-slate-500 text-sm mt-0.5">Sign in to your institutional account</p>
        </div>

        <form method="POST" action="{{ route('login.post') }}" class="space-y-4">
            @csrf

            {{-- Institution --}}
            <div>
                <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1.5">Institution</label>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" style="font-size:18px">account_balance</span>
                    <select name="institution_id"
                            class="w-full pl-9 pr-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-primary focus:border-primary text-sm outline-none appearance-none">
                        <option value="">Select institution…</option>
                        @foreach($institutions as $inst)
                        <option value="{{ $inst->id }}" {{ old('institution_id') == $inst->id ? 'selected' : '' }}>
                            {{ $inst->name }}
                        </option>
                        @endforeach
                    </select>
                </div>
            </div>

            {{-- Email --}}
            <div>
                <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1.5">Email</label>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" style="font-size:18px">alternate_email</span>
                    <input type="email" name="email" value="{{ old('email') }}"
                           placeholder="name@institution.edu"
                           class="w-full pl-9 pr-4 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-primary focus:border-primary text-sm outline-none"/>
                </div>
            </div>

            {{-- Password --}}
            <div>
                <div class="flex justify-between items-center mb-1.5">
                    <label class="block text-xs font-bold text-slate-500 uppercase tracking-wider">Password</label>
                    <a href="{{ route('password.request') }}" class="text-primary text-[11px] font-bold">Forgot?</a>
                </div>
                <div class="relative">
                    <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" style="font-size:18px">lock</span>
                    <input type="password" name="password" placeholder="••••••••"
                           class="w-full pl-9 pr-11 py-3 bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-primary focus:border-primary text-sm outline-none"
                           id="password-input"/>
                    <button type="button" onclick="togglePassword()" class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400">
                        <span class="material-symbols-outlined" id="password-icon" style="font-size:18px">visibility</span>
                    </button>
                </div>
            </div>

            {{-- Remember --}}
            <div class="flex items-center gap-2">
                <input type="checkbox" name="remember" id="remember" class="rounded border-slate-200 text-primary focus:ring-primary"/>
                <label for="remember" class="text-sm text-slate-600">Keep me signed in</label>
            </div>

            <button type="submit"
                    class="w-full py-3.5 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/20 hover:bg-primary-light active:scale-[0.98] transition-all mt-2">
                Sign In
            </button>
        </form>

        {{-- SSO divider --}}
        <div class="relative my-2">
            <div class="absolute inset-0 flex items-center"><div class="w-full border-t border-slate-100"></div></div>
            <div class="relative flex justify-center text-xs uppercase">
                <span class="bg-white px-4 text-slate-400 font-medium">Or continue with SSO</span>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-3">
            <button class="flex items-center justify-center gap-2 py-2.5 px-4 border border-slate-200 rounded-xl bg-white hover:bg-slate-50 transition-colors text-xs font-bold text-slate-700">
                <svg class="w-4 h-4" viewBox="0 0 24 24"><path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/><path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/><path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/><path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/></svg>
                Google
            </button>
            <button class="flex items-center justify-center gap-2 py-2.5 px-4 border border-slate-200 rounded-xl bg-white hover:bg-slate-50 transition-colors text-xs font-bold text-slate-700">
                <svg class="w-4 h-4" viewBox="0 0 23 23"><path fill="#f3f3f3" d="M0 0h23v23H0z"/><path fill="#f35325" d="M1 1h10v10H1z"/><path fill="#81bc06" d="M12 1h10v10H12z"/><path fill="#05a6f0" d="M1 12h10v10H1z"/><path fill="#ffba08" d="M12 12h10v10H12z"/></svg>
                Microsoft
            </button>
        </div>

        <p class="text-center text-slate-400 text-[11px] mt-2">
            Secure 256-bit encrypted connection.<br/>© {{ date('Y') }} OmniEdu Platforms.
        </p>
    </div>
</div>

{{-- Apply link --}}
<p class="text-center text-sm text-slate-500 mt-4">
    New student?
    <a href="{{ route('admissions.apply') }}" class="text-primary font-bold hover:underline">Apply for Admission</a>
</p>
<p class="browser-only text-center text-sm text-slate-500 mt-2"><a href="{{ route('install') }}" class="text-primary font-bold hover:underline">Get the app</a></p>
@endsection

@push('scripts')
<script>
    // People expect an app on their own phone to stay signed in. They can still untick it.
    if (matchMedia('(display-mode: standalone)').matches) document.getElementById('remember').checked = true;

    function togglePassword() {
        const input = document.getElementById('password-input');
        const icon  = document.getElementById('password-icon');
        input.type  = input.type === 'password' ? 'text' : 'password';
        icon.textContent = input.type === 'password' ? 'visibility' : 'visibility_off';
    }
</script>
@endpush
