@extends('layouts.guest')
@section('title', 'Get the App – OmniEdu')

@section('content')
<div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-6">
    <div class="flex items-center gap-4">
        <img src="{{ asset('icons/icon-192.png') }}" alt="" class="size-14">
        <div>
            <h1 class="text-xl font-black text-slate-900">Get the OmniEdu App</h1>
            <p class="text-sm text-slate-500">It opens from its own icon and always shows the latest version.</p>
        </div>
    </div>

    <p id="installed" hidden class="bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl px-4 py-3 text-sm">The app is installed. Open it from its icon.</p>
    <button id="install" hidden type="button" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Install Now</button>

    <div id="steps" class="space-y-5 text-sm text-slate-600">
        @foreach([
            'Android phone'       => ['Open this page in Chrome.', 'Tap the menu with three dots at the top.', 'Tap "Install app" or "Add to Home screen", and confirm.'],
            'iPhone or iPad'      => ['Open this page in Safari.', 'Tap the Share button.', 'Tap "Add to Home Screen". Leave "Open as Web App" on if you see it, and tap Add.'],
            'Windows computer'    => ['Open this page in Edge or Chrome.', 'Click the install icon at the right end of the address bar.', 'Click Install. The app is then in the Start menu.'],
        ] as $device => $steps)
        <section>
            <h2 class="font-bold text-slate-900 mb-1">{{ $device }}</h2>
            <ol class="list-decimal pl-5 space-y-1">@foreach($steps as $step)<li>{{ $step }}</li>@endforeach</ol>
        </section>
        @endforeach
    </div>

    @auth
    <p class="text-sm text-slate-600">To use the app without internet, open <a href="{{ route('offline') }}" class="text-primary font-bold hover:underline">Offline Work</a> in it once and set up the device.</p>
    @endauth

    <a href="{{ route('dashboard') }}" class="block text-center text-sm text-primary font-bold hover:underline">{{ auth()->check() ? 'Back to the dashboard' : 'Go to sign in' }}</a>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const button = document.getElementById('install'), installed = document.getElementById('installed'), steps = document.getElementById('steps');
    let ask;
    // Chrome and Edge offer this. Safari never does, so the steps stay on the page.
    addEventListener('beforeinstallprompt', event => { event.preventDefault(); ask = event; button.hidden = false; });
    button.addEventListener('click', async () => { button.hidden = true; ask.prompt(); });
    const done = () => { installed.hidden = false; steps.hidden = button.hidden = true; };
    addEventListener('appinstalled', done);
    if (matchMedia('(display-mode: standalone)').matches) done();
})();
</script>
@endpush
