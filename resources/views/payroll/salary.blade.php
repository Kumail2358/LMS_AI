@extends('layouts.app')
@section('title', 'Salary')

@section('content')
<div class="max-w-2xl mx-auto space-y-6">
    <div>
        <a href="{{ route('admin.salaries') }}" class="text-xs text-primary font-bold hover:underline">Back to salaries</a>
        <h2 class="text-xl font-black text-slate-900 mt-1">{{ $person->name }}</h2>
        <p class="text-sm text-slate-500">{{ $person->role->name }}</p>
    </div>
    <form method="POST" action="{{ route('admin.salaries.update', $person) }}" class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-4">
        @csrf @method('PUT')
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field name="basic" label="Basic salary each month" type="number" step="0.01" min="1" :value="$salary->basic" required />
            <x-field name="account" label="Bank account" maxlength="100" placeholder="Empty for cash" :value="$salary->account" />
            <x-field name="starts_on" label="First day of work" type="date" :value="$salary->starts_on?->toDateString()" />
            <x-field name="ends_on" label="Last day of work" type="date" :value="$salary->ends_on?->toDateString()" />
        </div>
        <p class="text-xs text-slate-500">The dates only matter in a month someone joins or leaves. They are then paid for part of the month.</p>
        <div class="space-y-2">
            <p class="text-xs font-bold text-slate-700 uppercase tracking-wider">Every month</p>
            <p class="text-xs text-slate-500">Allowances such as house rent, and deductions such as income tax or provident fund.</p>
            @for($i = 0; $i < $rows; $i++)
            @php $item = $salary->items[$i] ?? null; @endphp
            <div class="grid grid-cols-7 gap-2">
                <input type="text" name="items[{{ $i }}][name]" value="{{ old("items.{$i}.name", $item['name'] ?? '') }}" maxlength="50" placeholder="Name" aria-label="Name {{ $i + 1 }}" class="col-span-3 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm">
                <select name="items[{{ $i }}][kind]" aria-label="Kind {{ $i + 1 }}" class="col-span-2 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 pr-8 text-sm">
                    @foreach(\App\Models\Salary::KINDS as $kind => $label)<option value="{{ $kind }}" @selected(old("items.{$i}.kind", $item['kind'] ?? '') === $kind)>{{ $label }}</option>@endforeach
                </select>
                <input type="number" name="items[{{ $i }}][amount]" value="{{ old("items.{$i}.amount", $item['amount'] ?? '') }}" min="1" step="0.01" placeholder="Amount" aria-label="Amount {{ $i + 1 }}" class="col-span-2 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm">
            </div>
            @endfor
        </div>
        <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Save Salary</button>
    </form>
    @if($salary->exists)
    <form method="POST" action="{{ route('admin.salaries.destroy', $person) }}">@csrf @method('DELETE')<button type="submit" class="text-xs text-red-600 font-bold hover:underline">Take off the payroll</button></form>
    @endif
</div>
@endsection
