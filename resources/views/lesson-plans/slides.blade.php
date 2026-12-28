<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{ $lesson->title }}</title>
<style>
    @page { size: 297mm 167mm; margin: 0; }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    html, body { height: 100%; }
    body { font-family: system-ui, 'Segoe UI', Arial, sans-serif; background: #fff; color: #0f172a; }
    .slide { display: none; height: 100vh; height: 100dvh; padding: 7vh 7vw 14vh; overflow: auto; flex-direction: column; justify-content: center; border-top: 2vh solid #1A365D; overflow-wrap: anywhere; }
    .slide.now { display: flex; }
    .slide h1 { font-size: clamp(26px, 5.5vw, 84px); line-height: 1.2; color: #1A365D; margin-bottom: 4vh; }
    .slide ul { padding-inline-start: 1.2em; font-size: clamp(19px, 3.1vw, 48px); line-height: 1.45; }
    .slide li { margin-bottom: 1.6vh; }
    nav { position: fixed; inset: auto 0 0; padding: 12px; display: flex; gap: 8px; justify-content: center; align-items: center; flex-wrap: wrap; font-size: 14px; color: #475569; }
    nav button, nav a { padding: 8px 16px; background: #fff; color: #1A365D; border: 1px solid #1A365D; border-radius: 8px; font: inherit; font-weight: 700; text-decoration: none; cursor: pointer; }
    nav button:disabled { opacity: .35; }
    :fullscreen nav .extra { display: none; }
    @media print { nav { display: none; } .slide { display: flex; height: 167mm; overflow: hidden; break-after: page; padding: 14mm 20mm; border-top-width: 4mm; } .slide:last-of-type { break-after: auto; }
        .slide h1 { font-size: 34pt; margin-bottom: 8mm; } .slide ul { font-size: 20pt; } .slide li { margin-bottom: 3mm; } body { print-color-adjust: exact; -webkit-print-color-adjust: exact; } html, body { height: auto; } }
</style>
</head>
<body>
@foreach($lesson->content['slides'] as $slide)
<section class="slide{{ $loop->first ? ' now' : '' }}" aria-label="Slide {{ $loop->iteration }}">
    <h1 dir="auto">{{ $slide['title'] }}</h1>
    @if($slide['points'])<ul dir="auto">@foreach($slide['points'] as $point)<li>{{ $point }}</li>@endforeach</ul>@endif
</section>
@endforeach
<nav>
    <a class="extra" href="{{ route('lesson-plans.edit', [$subject, $gradeLevel, $lesson]) }}">Close</a>
    <button type="button" id="back">Back</button>
    <span id="place" aria-live="polite"></span>
    <button type="button" id="next">Next</button>
    <button type="button" id="full" class="extra">Full screen</button>
    <button type="button" class="extra" onclick="window.print()">Print or Save as PDF</button>
</nav>
<script>
(() => {
    const slides = [...document.querySelectorAll('.slide')], back = document.getElementById('back'), next = document.getElementById('next'), full = document.getElementById('full');
    let now = 0;
    const show = (number) => {
        now = Math.min(Math.max(number, 0), slides.length - 1);
        slides.forEach((slide, index) => slide.classList.toggle('now', index === now));
        document.getElementById('place').textContent = slides.length ? `${now + 1} of ${slides.length}` : 'No slides';
        back.disabled = now === 0;
        next.disabled = now >= slides.length - 1;
    };
    back.addEventListener('click', () => show(now - 1));
    next.addEventListener('click', () => show(now + 1));
    full.hidden = !document.documentElement.requestFullscreen;
    full.addEventListener('click', () => document.documentElement.requestFullscreen());
    document.addEventListener('keydown', (event) => {
        // Space on a button presses it, which would move twice.
        if (event.key === ' ' && event.target.closest('button, a')) return;
        const step = { ArrowRight: 1, ArrowDown: 1, PageDown: 1, ' ': 1, ArrowLeft: -1, ArrowUp: -1, PageUp: -1 }[event.key];
        if (step) { event.preventDefault(); show(now + step); }
    });
    show(0);
})();
</script>
</body>
</html>
