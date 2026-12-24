@php $content = $lesson->content; @endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{{ $lesson->title }}</title>
<style>
    @page { size: A4; margin: 14mm; }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: system-ui, 'Segoe UI', Arial, sans-serif; font-size: 14px; line-height: 1.6; color: #111; background: #fff; }
    .bar { padding: 12px; text-align: center; }
    .bar button { padding: 8px 20px; background: #1A365D; color: #fff; border: 0; border-radius: 8px; font-weight: 700; cursor: pointer; }
    main { max-width: 760px; margin: 0 auto; padding: 12px; overflow-wrap: anywhere; }
    h1 { font-size: 24px; line-height: 1.3; color: #1A365D; }
    h2 { font-size: 16px; color: #1A365D; margin: 20px 0 6px; border-bottom: 1px solid #cbd5e1; }
    h3 { font-size: 14px; display: flex; justify-content: space-between; gap: 12px; }
    .meta { color: #475569; }
    .block { margin-bottom: 12px; break-inside: avoid; }
    .block p, .homework { white-space: pre-line; }
    ul { padding-inline-start: 22px; }
    @media print { .bar { display: none; } main { padding: 0; } }
</style>
</head>
<body>
<div class="bar">@include('layouts._print-back')<button onclick="window.print()">Print or Save as PDF</button></div>
<main>
    <h1 dir="auto">{{ $lesson->title }}</h1>
    <p class="meta">{{ $subject->name }}, {{ $gradeLevel->name }}, {{ $lesson->minutes }} minutes</p>
    @foreach(['goals' => 'Goals', 'materials' => 'What to bring'] as $part => $title)
    @if($content[$part])<h2>{{ $title }}</h2><ul dir="auto">@foreach($content[$part] as $line)<li>{{ $line }}</li>@endforeach</ul>@endif
    @endforeach
    <h2>Steps</h2>
    @foreach($content['steps'] as $step)
    <div class="block"><h3 dir="auto"><span>{{ $loop->iteration }}. {{ $step['title'] }}</span><span dir="ltr">{{ $step['minutes'] }} min</span></h3><p dir="auto">{{ $step['text'] }}</p></div>
    @endforeach
    @if($content['homework'] !== '')<h2>Homework</h2><p dir="auto" class="homework">{{ $content['homework'] }}</p>@endif
    @if($content['slides'])
    <h2>Notes for the slides</h2>
    @foreach($content['slides'] as $slide)
    <div class="block"><h3 dir="auto"><span>{{ $loop->iteration }}. {{ $slide['title'] }}</span></h3><p dir="auto">{{ $slide['notes'] }}</p></div>
    @endforeach
    @endif
</main>
</body>
</html>
