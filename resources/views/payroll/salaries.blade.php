@extends('layouts.app')
@section('title', 'Salaries')

@section('content')
<div class="space-y-6">
    <div>
        <a href="{{ route('admin.payroll') }}" class="text-xs text-primary font-bold hover:underline">Back to payroll</a>
        <h2 class="text-xl font-black text-slate-900 mt-1">Salaries</h2>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b border-slate-200 text-xs font-bold text-slate-500 uppercase text-left">
                <tr><th class="px-5 py-3">Name</th><th class="px-5 py-3 text-right">Basic</th><th class="px-5 py-3 text-right">With allowances</th><th class="px-5 py-3">Bank account</th><th class="px-5 py-3"></th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($staff as $person)
                @php $salary = $salaries[$person->id] ?? null; @endphp
                <tr>
                    <td class="px-5 py-3 font-bold text-slate-900">{{ $person->name }}<span class="block text-xs font-normal text-slate-500">{{ $person->role->name }}{{ $person->campus ? ', ' . $person->campus->name : '' }}</span></td>
                    @if($salary)
                    <td class="px-5 py-3 text-right whitespace-nowrap">@money($salary->basic)</td>
                    <td class="px-5 py-3 text-right whitespace-nowrap">@money($salary->gross())</td>
                    <td class="px-5 py-3 text-slate-600">{{ $salary->account ?? 'Cash' }}</td>
                    @else
                    <td colspan="3" class="px-5 py-3 text-amber-700 font-bold">Not set</td>
                    @endif
                    <td class="px-5 py-3 text-right">
                        @if(auth()->user()->isAdmin() || !$person->is(auth()->user()))
                        <a href="{{ route('admin.salaries.edit', $person) }}" class="text-xs text-primary font-bold hover:underline">{{ $salary ? 'Edit' : 'Set' }}</a>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center py-10 text-slate-400">No staff accounts yet. Add them on the Users page.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if(!auth()->user()->campus_id)
    <form method="POST" action="{{ route('admin.salaries.rules') }}" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4 max-w-2xl">
        @csrf @method('PUT')
        <div>
            <h3 class="font-bold text-slate-900">Deduction Rules</h3>
            <p class="text-xs text-slate-500">One day's pay is the basic salary and allowances divided by the number of days here. It is taken off for each absence and each day of unpaid leave. A half day takes off half.</p>
        </div>
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field name="payroll_days" label="Divide salary by (days)" type="number" min="20" max="31" :value="$school->payroll_days" required />
            <x-field name="payroll_lates_per_day" label="Late days that cost one day's pay" type="number" min="0" max="31" :value="$school->payroll_lates_per_day" required />
        </div>
        <p class="text-xs text-slate-500">Enter 0 for late days if coming late should not cost anything.</p>
        <button type="submit" class="px-5 py-2.5 border border-primary text-primary rounded-xl font-bold text-sm hover:bg-primary/5">Save Rules</button>
    </form>
    @endif
</div>
@endsection
