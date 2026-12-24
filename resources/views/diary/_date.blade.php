<form method="GET" action="{{ route('diary') }}" class="flex items-end gap-2">
    @isset($section)<input type="hidden" name="section" value="{{ $section->id }}">@endisset
    <input type="date" name="date" aria-label="Day" value="{{ $date->toDateString() }}" max="{{ today()->toDateString() }}" onchange="this.form.submit()" class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm">
    <noscript><button type="submit" class="px-4 py-2.5 border border-slate-200 rounded-xl text-sm font-bold">Open</button></noscript>
</form>
