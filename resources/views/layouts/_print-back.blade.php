{{-- An installed app has no back button of its own, and print pages have no menu. --}}
<style>.app-back { display: none; } @media (display-mode: standalone) { .app-back { display: inline-block; } } @media print { .app-back { display: none; } }</style>
<button type="button" class="app-back" style="margin:0 8px 16px 0;padding:8px 20px;background:#fff;color:#1A365D;border:1px solid #1A365D;border-radius:8px;font-weight:700;cursor:pointer" onclick="history.length > 1 ? history.back() : location.href = @js(route('dashboard'))">Back</button>
