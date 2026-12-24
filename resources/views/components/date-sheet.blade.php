{{-- The papers of one grade in date order. --}}
@props(['papers'])
<table class="w-full text-sm">
    <thead class="text-xs font-bold text-slate-500 uppercase text-left border-b border-slate-100">
        <tr><th class="py-2 pr-4">Date</th><th class="py-2 pr-4">Time</th><th class="py-2 pr-4">Subject</th><th class="py-2 pr-4">Room</th><th class="py-2 text-right">Marks</th></tr>
    </thead>
    <tbody class="divide-y divide-slate-50">
        @foreach($papers->sortBy(fn ($paper) => [$paper->date?->toDateString() ?? '9999', $paper->starts_at]) as $paper)
        <tr>
            <td class="py-2.5 pr-4 font-bold text-slate-900">{{ $paper->date?->format('D, d M Y') ?? 'Not set' }}</td>
            <td class="py-2.5 pr-4 text-slate-600">{{ $paper->starts_at ? "{$paper->starts_at} to {$paper->ends_at}" : '' }}</td>
            <td class="py-2.5 pr-4 text-slate-900">{{ $paper->subject->name }}</td>
            <td class="py-2.5 pr-4 text-slate-600">{{ $paper->room }}</td>
            <td class="py-2.5 text-right text-slate-600">{{ $paper->total_marks }}</td>
        </tr>
        @endforeach
    </tbody>
</table>
