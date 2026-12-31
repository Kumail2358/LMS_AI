{{-- What lets the website be installed as an app. The files are in public/. --}}
<link rel="manifest" href="{{ asset('manifest.json') }}">
<meta name="theme-color" content="#1A365D">
<meta name="apple-mobile-web-app-title" content="OmniEdu">
<link rel="icon" href="{{ asset('icons/icon.svg') }}" type="image/svg+xml">
<link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
{{-- Things that only make sense in a browser --}}
<style>@media (display-mode: standalone) { .browser-only { display: none !important; } }</style>
{{-- Keeps a device that was set up for it ready to work without internet, and sends what was written meanwhile --}}
<meta name="offline" data-root="{{ url('/') }}/" data-user="{{ auth()->id() }}">
@vite('resources/js/offline/shell.js')
<script>navigator.serviceWorker?.register(@json(asset('sw.js')));</script>
