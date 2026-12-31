{{-- Labelled input, or a dropdown when "options" (value => text) is given. --}}
@props(['name', 'label', 'type' => 'text', 'value' => null, 'options' => null, 'placeholder' => null])
@php
// "a[1]" is "a.1" in old input and in errors.
$key      = str_replace(['[', ']'], ['.', ''], $name);
$selected = old($key, $value);
$classes  = 'w-full bg-slate-50 border rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none '
    . ($errors->has($key) ? 'border-red-400' : 'border-slate-200');
@endphp
<div>
    <label for="field-{{ $name }}" class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">{{ $label }}{{ $attributes->has('required') ? ' *' : '' }}</label>
    @if($options !== null)
    <select id="field-{{ $name }}" name="{{ $name }}" {{ $attributes->class($classes) }}>
        @if($placeholder)<option value="">{{ $placeholder }}</option>@endif
        @foreach($options as $optionValue => $text)
        <option value="{{ $optionValue }}" @selected((string) $selected === (string) $optionValue)>{{ $text }}</option>
        @endforeach
    </select>
    @else
    <input id="field-{{ $name }}" type="{{ $type }}" name="{{ $name }}" value="{{ $type === 'password' ? '' : $selected }}" placeholder="{{ $placeholder }}" {{ $attributes->class($classes) }}>
    @endif
    @error($key)<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
</div>
