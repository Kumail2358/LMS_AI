{{-- Campus dropdown. A school with one campus is not asked to choose. --}}
@props(['campuses', 'value' => null])
@if($campuses->count() > 1)
<x-field name="campus_id" label="Campus" :options="$campuses->pluck('name', 'id')" :value="$value" required />
@else
<input type="hidden" name="campus_id" value="{{ $campuses->first()?->id }}">
@endif
