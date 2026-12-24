<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="utf-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
    <meta name="csrf-token" content="{{ csrf_token() }}"/>
    <title>@yield('title', 'OmniEdu')</title>

    <link href="https://fonts.googleapis.com/css2?family=Lexend:wght@300;400;500;600;700&display=swap" rel="stylesheet"/>
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet"/>
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary:'#1A365D','primary-light':'#2C5282',
                        'bg-page':'#F3F4F6',
                    },
                    fontFamily: { display: ['Lexend','sans-serif'] },
                    borderRadius: { DEFAULT:'0.25rem',lg:'0.5rem',xl:'0.75rem','2xl':'1rem',full:'9999px' },
                }
            }
        }
    </script>
    <style>
        body { font-family:'Lexend',sans-serif; }
        .material-symbols-outlined { font-variation-settings:'FILL' 0,'wght' 400,'GRAD' 0,'opsz' 24; }
    </style>
    @include('layouts._app-head')
    @stack('styles')
</head>
<body class="font-display bg-bg-page min-h-screen flex items-center justify-center p-4">
    <div class="w-full max-w-md">
        @if(session('status'))
        <div class="mb-4 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl px-4 py-3 text-sm">
            {{ session('status') }}
        </div>
        @endif
        @if($errors->any())
        <div class="mb-4 bg-red-50 border border-red-200 text-red-800 rounded-xl px-4 py-3 text-sm">
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach
            </ul>
        </div>
        @endif
        @yield('content')
    </div>
    @stack('scripts')
</body>
</html>
