@extends('layouts.app')
@section('title', 'Scholarships')

@section('content')
<div class="space-y-6">
    <div class="flex items-center gap-4">
        <a href="{{ route('admin.fees') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors" aria-label="Back to fees">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <div>
            <h2 class="text-xl font-black text-slate-900">Scholarships</h2>
            <p class="text-sm text-slate-500">Taken off a student's bills automatically. A student can have several, and they are added together.</p>
        </div>
    </div>

    <div class="grid lg:grid-cols-3 gap-6 items-start">
        @if(!auth()->user()->campus_id)
        <form method="POST" action="{{ route('admin.fees.scholarships.store') }}" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
            <h3 class="font-bold text-slate-900">@csrf Add Scholarship</h3>
            @include('fees._scholarship-fields', ['scholarship' => null])
            <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm hover:opacity-90">Add Scholarship</button>
        </form>
        @endif

        <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-slate-50 border-b border-slate-200 text-xs font-bold text-slate-500 uppercase text-left">
                    <tr><th class="px-5 py-3">Scholarship</th><th class="px-3 py-3 text-right">Off each month</th><th class="px-3 py-3 text-right">Students</th><th class="px-5 py-3"></th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($scholarships as $scholarship)
                    <tr class="align-top">
                        <td class="px-5 py-3 font-bold text-slate-900">
                            {{ $scholarship->name }}
                            @unless($scholarship->is_active)<span class="ml-1 px-2 py-0.5 rounded-full text-xs bg-slate-100 text-slate-600">Off</span>@endunless
                            @if($scholarship->description)<span class="block text-xs font-normal text-slate-500">{{ $scholarship->description }}</span>@endif
                        </td>
                        <td class="px-3 py-3 text-right whitespace-nowrap">@include('fees._scholarship-value')<span class="block text-xs text-slate-500 whitespace-normal">off {{ $scholarship->scope }}</span></td>
                        <td class="px-3 py-3 text-right">{{ $scholarship->students_count }}</td>
                        <td class="px-5 py-3 text-right whitespace-nowrap"><a href="{{ route('admin.fees.scholarships.show', $scholarship) }}" class="text-xs text-primary font-bold hover:underline">Open</a></td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="text-center py-10 text-slate-400">No scholarships yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
