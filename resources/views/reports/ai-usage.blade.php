@extends('layouts.app')
@section('title', 'AI Usage')

@section('content')
@php
    $share   = fn (float $cost) => $limit > 0 ? round($cost / $limit * 100, 1) : 0;
    $percent = $limit > 0 ? min(100, $share($used)) : 100;
@endphp
<div class="space-y-6">
    <div>
        <h2 class="text-xl font-black text-slate-900">AI Usage</h2>
        <p class="text-sm text-slate-500">Your school has an AI allowance for each month, based on its number of active students. <a href="{{ route('admin.institution') }}#ai" class="text-primary font-bold hover:underline">Change the limit</a></p>
    </div>

    <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-2">
        @if($limit > 0)
        <p class="text-sm font-bold text-slate-900">{{ $percent }}% of the allowance for {{ today()->format('F Y') }} is used</p>
        <div class="h-3 rounded-full bg-slate-100 overflow-hidden"><div class="h-full bg-primary" style="width: {{ $percent }}%"></div></div>
        <p class="text-xs text-slate-500">A new allowance starts on {{ today()->startOfMonth()->addMonth()->format('j F') }}. When it is used up, AI pauses until then. Everything else keeps working.</p>
        @else
        <p class="text-sm font-bold text-slate-900">Your school has no AI allowance.</p>
        @endif
    </div>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
        <h3 class="font-bold text-slate-900 px-5 py-4">Every Use</h3>
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-y border-slate-200 text-xs font-bold text-slate-500 uppercase">
                <tr><th class="px-5 py-3 text-left">When</th><th class="px-5 py-3 text-left">Who</th><th class="px-5 py-3 text-left">For</th><th class="px-5 py-3 text-left">Result</th><th class="px-5 py-3 text-right">Share of a month</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse($requests as $row)
                <tr>
                    <td class="px-5 py-2.5 whitespace-nowrap">{{ $row->created_at->format('d M Y, H:i') }}</td>
                    <td class="px-5 py-2.5">{{ $row->user->name ?? 'Deleted account' }}</td>
                    <td class="px-5 py-2.5">{{ \App\Models\AiRequest::FEATURES[$row->feature] }}</td>
                    <td class="px-5 py-2.5">{{ \App\Models\AiRequest::STATUSES[$row->status] }}</td>
                    <td class="px-5 py-2.5 text-right">{{ $share($row->cost) }}%</td>
                </tr>
                @empty
                <tr><td colspan="5" class="px-5 py-6 text-center text-slate-400">AI has not been used yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $requests->links() }}
</div>
@endsection
