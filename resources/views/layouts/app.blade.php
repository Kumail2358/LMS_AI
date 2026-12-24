<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <meta name="csrf-token" content="{{ csrf_token() }}"/>
    <title>@yield('title', 'OmniEdu') – LMS</title>

    {{-- Fonts --}}
    <link href="https://fonts.googleapis.com/css2?family=Lexend:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>

    {{-- Tailwind via CDN (for dev – swap for compiled CSS in production) --}}
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary:       '#1A365D',
                        'primary-light':'#2C5282',
                        'primary-dark': '#102040',
                        charcoal:      '#2D2D2D',
                        'bg-page':     '#F3F4F6',
                        surface:       '#FFFFFF',
                    },
                    fontFamily: { display: ['Lexend','sans-serif'] },
                    borderRadius: {
                        DEFAULT:'0.25rem', lg:'0.5rem', xl:'0.75rem',
                        '2xl':'1rem', full:'9999px'
                    },
                }
            }
        }
    </script>

    <style>
        body { font-family: 'Lexend', sans-serif; }
        .material-symbols-outlined { font-variation-settings: 'FILL' 0,'wght' 400,'GRAD' 0,'opsz' 24; font-size:20px; }
        .fill-icon { font-variation-settings: 'FILL' 1,'wght' 400,'GRAD' 0,'opsz' 24; }
        #sidebar { transition: width .25s ease; }
        .sidebar-collapsed #sidebar { width: 4rem; }
        .sidebar-collapsed .sidebar-label { display: none; }
        .sidebar-collapsed .sidebar-logo-text { display: none; }
        @media print { aside, header, footer { display: none !important; } }
    </style>
    @include('layouts._app-head')
    @stack('styles')
</head>
<body class="font-display h-full bg-bg-page text-charcoal antialiased">

{{-- Sidebar + Main Layout --}}
<div class="flex h-full min-h-screen" id="app-shell">

    {{-- ── Sidebar ──────────────────────────────────────────────── --}}
    <aside id="sidebar"
           class="hidden md:flex flex-col bg-primary text-white w-64 min-h-screen sticky top-0 flex-shrink-0 overflow-hidden z-30">

        {{-- Logo --}}
        <div class="flex items-center gap-3 px-5 py-5 border-b border-white/10">
            <div class="size-9 bg-white rounded-lg flex items-center justify-center flex-shrink-0">
                <span class="material-symbols-outlined text-primary fill-icon" style="font-size:22px">school</span>
            </div>
            <span class="sidebar-logo-text font-bold text-lg tracking-tight">OmniEdu</span>
        </div>

        {{-- User badge --}}
        @auth
        <div class="flex items-center gap-3 px-5 py-4 border-b border-white/10">
            <div class="size-9 rounded-full bg-white/20 flex items-center justify-center text-sm font-bold flex-shrink-0">
                {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
            </div>
            <div class="sidebar-label min-w-0">
                <p class="text-sm font-semibold truncate">{{ auth()->user()->name }}</p>
                <p class="text-xs text-white/60 ">{{ auth()->user()->role?->name }}</p>
            </div>
        </div>
        @endauth

        {{-- Navigation --}}
        <nav class="flex-1 px-3 py-4 overflow-y-auto space-y-1">
            @include('layouts._sidebar-nav')
        </nav>

        {{-- Logout --}}
        @auth
        <div class="px-3 pb-4 border-t border-white/10 pt-3">
            <a href="{{ route('install') }}" class="browser-only flex items-center gap-3 px-3 py-2.5 rounded-lg text-white/70 hover:text-white hover:bg-white/10 text-sm font-medium">
                <span class="material-symbols-outlined">install_mobile</span>
                <span class="sidebar-label">Get the App</span>
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit"
                        class="flex items-center gap-3 w-full px-3 py-2.5 rounded-lg text-white/70 hover:text-white hover:bg-white/10 transition-colors text-sm font-medium">
                    <span class="material-symbols-outlined">logout</span>
                    <span class="sidebar-label">Sign Out</span>
                </button>
            </form>
        </div>
        @endauth
    </aside>

    {{-- ── Content Area ─────────────────────────────────────────── --}}
    <div class="flex flex-col flex-1 min-w-0 overflow-x-hidden">

        {{-- Top Bar --}}
        <header class="sticky top-0 z-20 flex items-center gap-4 bg-white border-b border-slate-200 px-4 md:px-6 h-16 shadow-sm">
            {{-- Mobile menu toggle --}}
            <button id="mobile-menu-btn" class="md:hidden p-2 rounded-lg hover:bg-slate-100 text-slate-600">
                <span class="material-symbols-outlined">menu</span>
            </button>

            {{-- Page title --}}
            <div class="flex-1">
                <h1 class="text-sm font-bold text-primary uppercase tracking-widest">@yield('title', 'Dashboard')</h1>
            </div>

            {{-- Right actions --}}
            @auth
            <div class="flex items-center gap-3">
                {{-- Notifications --}}
                <a href="{{ route('communications.notifications') }}"
                   class="relative p-2 rounded-full hover:bg-slate-100 text-slate-600 transition-colors">
                    <span class="material-symbols-outlined">notifications</span>
                    {{-- Badge --}}
                    @php $unread = auth()->user()->notifications()->where('is_read',false)->count(); @endphp
                    @if($unread > 0)
                    <span class="absolute top-1.5 right-1.5 size-2 rounded-full bg-red-500"></span>
                    @endif
                </a>

                {{-- Messages --}}
                <a href="{{ route('communications.inbox') }}"
                   class="relative p-2 rounded-full hover:bg-slate-100 text-slate-600 transition-colors">
                    <span class="material-symbols-outlined">mail</span>
                </a>

                {{-- Profile --}}
                <a href="{{ route('profile') }}"
                   class="size-9 rounded-full bg-primary text-white flex items-center justify-center text-sm font-bold hover:bg-primary-light transition-colors">
                    {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                </a>
            </div>
            @endauth
        </header>

        {{-- Flash Messages --}}
        @if(session('success') || session('error'))
        <div class="px-4 md:px-6 pt-4">
            @if(session('success'))
            <div class="flex items-center gap-3 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl px-4 py-3 text-sm">
                <span class="material-symbols-outlined text-emerald-600" style="font-size:18px">check_circle</span>
                {{ session('success') }}
            </div>
            @endif
            @if(session('error'))
            <div class="flex items-center gap-3 bg-red-50 border border-red-200 text-red-800 rounded-xl px-4 py-3 text-sm">
                <span class="material-symbols-outlined text-red-600" style="font-size:18px">error</span>
                {{ session('error') }}
            </div>
            @endif
        </div>
        @endif

        {{-- Validation Errors --}}
        @if($errors->any())
        <div class="px-4 md:px-6 pt-4">
            <div class="bg-red-50 border border-red-200 text-red-800 rounded-xl px-4 py-3 text-sm">
                <p class="font-semibold mb-1">Please fix the following errors:</p>
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
        @endif

        {{-- Main Content --}}
        <main class="flex-1 px-4 md:px-6 py-6">
            @yield('content')
        </main>

        {{-- Footer --}}
        <footer class="text-center text-xs text-slate-400 py-4 border-t border-slate-100">
            © {{ date('Y') }} OmniEdu Platforms. All rights reserved.
        </footer>
    </div>
</div>

{{-- Mobile Sidebar Overlay --}}
<div id="mobile-overlay"
     class="hidden fixed inset-0 bg-black/50 z-40 md:hidden"
     onclick="closeMobileSidebar()"></div>

{{-- Mobile Sidebar --}}
<aside id="mobile-sidebar"
       class="fixed top-0 left-0 h-full w-72 bg-primary text-white z-50 transform -translate-x-full transition-transform duration-300 md:hidden overflow-y-auto">
    <div class="flex items-center justify-between px-5 py-5 border-b border-white/10">
        <div class="flex items-center gap-3">
            <div class="size-9 bg-white rounded-lg flex items-center justify-center">
                <span class="material-symbols-outlined text-primary fill-icon" style="font-size:22px">school</span>
            </div>
            <span class="font-bold text-lg tracking-tight">OmniEdu</span>
        </div>
        <button onclick="closeMobileSidebar()" class="p-1 rounded-lg hover:bg-white/10">
            <span class="material-symbols-outlined">close</span>
        </button>
    </div>
    <nav class="px-3 py-4 space-y-1">@include('layouts._sidebar-nav')</nav>
    @auth
    <div class="px-3 pb-4 border-t border-white/10 pt-3">
            <a href="{{ route('install') }}" class="browser-only flex items-center gap-3 px-3 py-2.5 rounded-lg text-white/70 hover:text-white hover:bg-white/10 text-sm font-medium">
                <span class="material-symbols-outlined">install_mobile</span>
                <span class="sidebar-label">Get the App</span>
            </a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="flex items-center gap-3 w-full px-3 py-2.5 rounded-lg text-white/70 hover:text-white hover:bg-white/10 text-sm font-medium">
                <span class="material-symbols-outlined">logout</span>
                Sign Out
            </button>
        </form>
    </div>
    @endauth
</aside>

<script>
    function openMobileSidebar() {
        document.getElementById('mobile-sidebar').classList.remove('-translate-x-full');
        document.getElementById('mobile-overlay').classList.remove('hidden');
    }
    function closeMobileSidebar() {
        document.getElementById('mobile-sidebar').classList.add('-translate-x-full');
        document.getElementById('mobile-overlay').classList.add('hidden');
    }
    document.getElementById('mobile-menu-btn')?.addEventListener('click', openMobileSidebar);
</script>

@stack('scripts')
</body>
</html>
