@extends('layouts.app')
@section('title', 'Expenses')

@section('content')
@php $key = $month->format('Y-m'); @endphp
<div class="space-y-6">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div>
            <h2 class="text-xl font-black text-slate-900">Expenses, {{ $month->format('F Y') }}</h2>
            <p class="text-sm text-slate-500">@money($total) spent{{ request('category') ? ' in this category' : '' }}</p>
        </div>
        <div class="flex gap-2 flex-wrap">
            <form method="GET" class="flex gap-2 flex-wrap">
                <select name="category" aria-label="Category" class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 pr-9 text-sm">
                    <option value="">All categories</option>
                    @foreach($categories as $category)<option value="{{ $category->id }}" @selected(request('category') == $category->id)>{{ $category->name }}</option>@endforeach
                </select>
                <input type="month" name="month" aria-label="Month" value="{{ $key }}" class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 text-sm">
                <button type="submit" class="px-5 py-2.5 border border-primary text-primary rounded-xl text-sm font-bold hover:bg-primary/5">Show</button>
            </form>
            <a href="{{ route('admin.expenses.download', array_filter(['month' => $key, 'category' => request('category')])) }}" class="px-5 py-2.5 border border-slate-200 bg-white text-slate-700 rounded-xl font-bold text-sm hover:bg-slate-50">Excel</a>
        </div>
    </div>

    <div class="grid lg:grid-cols-3 gap-6 items-start">
        <form method="POST" action="{{ route('admin.expenses.store') }}" enctype="multipart/form-data" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
            <div>
                @csrf
                <input type="hidden" name="form_id" value="{{ \Illuminate\Support\Str::uuid() }}">
                <h3 class="font-bold text-slate-900">New Voucher</h3>
                <p class="text-xs text-slate-500">Salaries come from payroll, so do not enter them here.</p>
            </div>
            <x-field name="expense_category_id" label="Category" placeholder="Choose a category" :options="$categories->pluck('name', 'id')" required />
            <x-campus-field :campuses="$campuses" />
            <x-field name="payee" label="Paid to" maxlength="100" required />
            <x-field name="amount" label="Amount" type="number" step="0.01" min="0.01" required />
            <x-field name="spent_on" label="Date" type="date" :value="today()->toDateString()" :max="today()->toDateString()" required />
            <x-field name="method" label="Paid by" :options="\App\Models\Payment::OFFICE_METHODS" required />
            <x-field name="reference" label="Cheque or transfer number" maxlength="100" />
            <x-field name="description" label="What for" maxlength="500" />
            <x-field name="bill" label="Bill (photo or PDF, up to 5 MB)" type="file" accept=".jpg,.jpeg,.png,.pdf" />
            <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Save Voucher</button>
        </form>

        <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200 text-xs font-bold text-slate-500 uppercase text-left">
                    <tr><th class="px-5 py-3">Voucher</th><th class="px-3 py-3">Paid to</th><th class="px-3 py-3">Category</th><th class="px-3 py-3 text-right">Amount</th><th class="px-5 py-3"></th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($expenses as $expense)
                    <tr class="align-top {{ $expense->cancelled_at ? 'text-slate-400' : '' }}">
                        <td class="px-5 py-3 whitespace-nowrap font-bold">{{ $expense->voucher_number }}<span class="block text-xs font-normal text-slate-500">{{ $expense->spent_on->format('d M Y') }}</span></td>
                        <td class="px-3 py-3">{{ $expense->payee }}@if($expense->description)<span class="block text-xs text-slate-500">{{ $expense->description }}</span>@endif</td>
                        <td class="px-3 py-3">{{ $expense->category->name }}@if($campuses->count() > 1)<span class="block text-xs text-slate-500">{{ $expense->campus->name }}</span>@endif</td>
                        <td class="px-3 py-3 text-right whitespace-nowrap font-bold {{ $expense->cancelled_at ? 'line-through' : '' }}">@money($expense->amount)</td>
                        <td class="px-5 py-3 text-right"><a href="{{ route('admin.expenses.show', $expense) }}" class="text-xs text-primary font-bold hover:underline">{{ $expense->cancelled_at ? 'Cancelled' : 'Open' }}</a></td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="text-center py-10 text-slate-400">No vouchers for this month.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <div class="px-5 py-3">{{ $expenses->links() }}</div>
        </div>
    </div>

    @if(!auth()->user()->campus_id)
    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-3 max-w-xl">
        <h3 class="font-bold text-slate-900">Categories</h3>
        @foreach([...$categories, null] as $category)
        @php $bag = $errors->getBag($category ? "category{$category->id}" : 'newCategory'); @endphp
        <div class="flex flex-wrap items-center gap-2">
            <form method="POST" action="{{ $category ? route('admin.expenses.categories.update', $category) : route('admin.expenses.categories.store') }}" class="flex flex-1 gap-2">
                @csrf
                @if($category)@method('PUT')@endif
                <input type="text" name="name" value="{{ $category?->name }}" maxlength="50" required placeholder="New category" aria-label="{{ $category ? "Name of {$category->name}" : 'New category' }}" class="flex-1 min-w-0 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 text-sm">
                <button type="submit" class="px-4 py-2 border border-primary text-primary rounded-lg text-xs font-bold hover:bg-primary/5">{{ $category ? 'Save' : 'Add' }}</button>
            </form>
            @if($category)
            <form method="POST" action="{{ route('admin.expenses.categories.destroy', $category) }}">@csrf @method('DELETE')<button type="submit" class="px-2 py-2 text-xs text-red-600 font-bold hover:underline">Delete</button></form>
            @endif
            @if($bag->any())<p class="w-full text-red-500 text-xs">{{ $bag->first() }}</p>@endif
        </div>
        @endforeach
    </div>
    @endif
</div>
@endsection
