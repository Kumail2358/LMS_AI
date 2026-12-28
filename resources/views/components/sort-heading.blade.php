{{-- A table heading that sorts the list by its column. Clicking it again turns the order around. "first" is the order of the first click. --}}
@props(['column', 'label', 'first' => 'asc'])
@php
$current = request('sort') === $column ? (request('direction') === 'desc' ? 'desc' : 'asc') : null;
$next    = $current ? ($current === 'asc' ? 'desc' : 'asc') : $first;
@endphp
<th {{ $attributes->class('px-5 py-3.5') }} @if($current) aria-sort="{{ $current === 'asc' ? 'ascending' : 'descending' }}" @endif>
    <a href="{{ request()->fullUrlWithQuery(['sort' => $column, 'direction' => $next, 'page' => null]) }}" class="uppercase whitespace-nowrap hover:text-primary {{ $current ? 'text-primary' : '' }}">{{ $label }} <span aria-hidden="true">{{ ['asc' => '↑', 'desc' => '↓'][$current] ?? '↕' }}</span></a>
</th>
