@extends('layouts.app')
@section('title', $quiz->title)

@section('content')
<form id="quiz" method="POST" action="{{ route('quizzes.finish', $quiz) }}" data-save="{{ route('quizzes.save', $quiz) }}" data-seconds="{{ max(0, (int) now()->diffInSeconds($attempt->ends_at)) }}" class="max-w-3xl mx-auto" autocomplete="off">
    @csrf
    <div class="space-y-4">
        <div class="sticky top-20 z-10 bg-white border border-slate-200 rounded-xl px-5 py-3 shadow-sm flex items-center justify-between gap-4">
            <div class="min-w-0"><h2 class="font-black text-slate-900 truncate">{{ $quiz->title }}</h2><p id="saved" role="status" class="text-xs text-slate-500">Answers are saved as you go.</p></div>
            <p class="text-right"><span class="block text-xs text-slate-500">Time left</span><strong id="clock" class="text-lg tabular-nums text-slate-900">{{ $attempt->ends_at->format('g:i A') }}</strong></p>
        </div>

        @foreach($attempt->questions() as $question)
        @php $given = $attempt->answers[$question->id] ?? null; $name = "answers[{$question->id}]"; @endphp
        <fieldset class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <legend class="sr-only">Question {{ $loop->iteration }}</legend>
            <p class="text-xs text-slate-500 mb-1">Question {{ $loop->iteration }} of {{ $loop->count }}, {{ $question->marks }} mark(s){{ $question->type === 'many' ? '. Tick every right answer' : '' }}</p>
            <p dir="auto" class="font-bold text-slate-900 whitespace-pre-line break-words mb-3">{{ $question->text }}</p>
            @if($question->type === 'typed')
            <input type="text" name="{{ $name }}" dir="auto" value="{{ $given }}" maxlength="500" aria-label="Your answer" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none">
            @else
            <div class="space-y-2">
                @foreach($attempt->options($question) as $number => $option)
                <label class="flex items-center gap-3 border border-slate-200 rounded-xl px-4 py-3 text-sm cursor-pointer hover:border-primary">
                    <input type="{{ $question->type === 'many' ? 'checkbox' : 'radio' }}" name="{{ $name }}{{ $question->type === 'many' ? '[]' : '' }}" value="{{ $number }}" @checked(in_array($number, (array) $given, true)) class="size-5 border-slate-300 text-primary focus:ring-primary {{ $question->type === 'many' ? 'rounded' : '' }}">
                    <span dir="auto" class="flex-1 min-w-0 break-words">{{ $option }}</span>
                </label>
                @endforeach
            </div>
            @endif
        </fieldset>
        @endforeach

        <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Finish and Hand In</button>
    </div>
</form>
<script>
(() => {
    const form = document.getElementById('quiz'), clock = document.getElementById('clock'), saved = document.getElementById('saved');
    // Counted from the server's answer, so a wrong clock on the device changes nothing.
    const end = performance.now() + form.dataset.seconds * 1000;
    let timer, changed = false, handingIn = false;

    const handIn = () => { handingIn = true; form.submit(); };
    const tick = () => {
        const left = Math.max(0, Math.round((end - performance.now()) / 1000));
        const hours = Math.floor(left / 3600), minutes = Math.floor(left / 60) % 60, seconds = left % 60;
        clock.textContent = (hours ? hours + ':' + String(minutes).padStart(2, '0') : minutes) + ':' + String(seconds).padStart(2, '0');
        clock.classList.toggle('text-red-600', left <= 60);
        if (left === 0 && !handingIn) handIn();
    };
    const save = async () => {
        if (handingIn) return;
        changed = false;
        try {
            const answer = await fetch(form.dataset.save, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' } });
            if (!answer.ok) throw new Error(answer.status);
            if (!changed) saved.textContent = 'All answers saved.';
        } catch {
            saved.textContent = 'Not saved. Check your internet connection. Trying again.';
            changed = true;
            timer = setTimeout(save, 5000);
        }
    };

    form.addEventListener('input', () => { changed = true; saved.textContent = 'Saving'; clearTimeout(timer); timer = setTimeout(save, 700); });
    form.addEventListener('submit', event => {
        if (!confirm('Hand in your answers? You cannot change them afterwards.')) event.preventDefault();
        else handingIn = true;
    });
    // Back from the result page shows the old questions, so ask the server again.
    window.addEventListener('pageshow', event => { if (event.persisted) location.reload(); });
    tick();
    setInterval(tick, 500);
})();
</script>
@endsection
