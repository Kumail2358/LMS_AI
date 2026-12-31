{{-- One button that goes to the next attendance status on every click. resources/js/status-button.js does the clicking. --}}
@props(['name', 'value', 'cycle', 'person', 'others' => []])
@php
    // $cycle and $others are labels by status. The button shows $others too, but a click never leads to them.
    $colors   = ['present' => 'emerald', 'late' => 'amber', 'half_day' => 'violet', 'absent' => 'red', 'leave' => 'blue', 'excused' => 'blue'];
    $statuses = collect($cycle + $others)->map(fn ($label, $status) => [$label, $colors[$status]]);
    [$label, $color] = $statuses[$value] ?? $statuses->first();
@endphp
{{-- Without autocomplete="off" a browser may put back an old status after a reload, while the button shows another. --}}
<input type="hidden" name="{{ $name }}" value="{{ $statuses->has($value) ? $value : $statuses->keys()->first() }}" autocomplete="off">
<button type="button" data-cycle="{{ json_encode(array_keys($cycle)) }}" data-statuses="{{ $statuses->toJson() }}" data-person="{{ $person }}" data-color="{{ $color }}"
        aria-label="{{ $person }}: {{ $label }}. Click to change." class="status-button bg-{{ $color }}-50 border-{{ $color }}-200 text-{{ $color }}-700">{{ $label }}</button>
@once
@push('scripts')
@vite('resources/js/status-button.js')
@endpush
@endonce
