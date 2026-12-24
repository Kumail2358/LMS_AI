{{-- Needs $action and $topics --}}
@php $control = 'bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm'; @endphp
<form method="GET" action="{{ $action }}" class="flex gap-2 flex-wrap">
    <input type="search" name="search" value="{{ request('search') }}" placeholder="Search" aria-label="Search" class="{{ $control }} w-40">
    <select name="topic" aria-label="Topic" class="{{ $control }} max-w-48">
        <option value="">All topics</option>
        @foreach($topics as $id => $title)<option value="{{ $id }}" @selected((int) request('topic') === $id)>{{ $title }}</option>@endforeach
    </select>
    <select name="difficulty" aria-label="Difficulty" class="{{ $control }}">
        <option value="">Any difficulty</option>
        @foreach(\App\Models\Question::DIFFICULTIES as $key => $label)<option value="{{ $key }}" @selected(request('difficulty') === $key)>{{ $label }}</option>@endforeach
    </select>
    <button type="submit" class="px-4 py-2 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5">Filter</button>
</form>
