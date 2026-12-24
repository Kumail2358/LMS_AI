{{-- Links to the same page for each of a parent's children. "query" holds what else to keep in the address. --}}
@props(['children', 'student', 'route', 'query' => []])
@if($children->count() > 1)
<div class="flex gap-2 flex-wrap print:hidden">
    @foreach($children as $child)
    <a href="{{ route($route, ['student' => $child->id] + $query) }}" class="px-4 py-2 rounded-xl text-sm font-bold {{ $child->is($student) ? 'bg-primary text-white' : 'bg-white border border-slate-200 text-slate-600 hover:border-primary' }}">{{ $child->user->name }}</a>
    @endforeach
</div>
@endif
