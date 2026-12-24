@extends('layouts.app')
@section('title', 'Certificate')

@section('content')
<div class="max-w-3xl mx-auto space-y-6">
    <div class="flex items-center justify-between gap-3 flex-wrap">
        <div>
            <a href="{{ route('admin.certificates') }}" class="text-xs text-primary font-bold hover:underline">Back to certificates</a>
            <h2 class="text-xl font-black text-slate-900 mt-1">{{ $certificate->title }} {{ $certificate->serial }}</h2>
            <p class="text-sm text-slate-500">{{ $certificate->student_name }}. Issued {{ $certificate->issued_on->format('d M Y') }}{{ $certificate->issuer ? " by {$certificate->issuer->name}" : '' }}.</p>
        </div>
        @if(!$certificate->cancelled_at)
        <a href="{{ route('admin.certificates.print', $certificate) }}" target="_blank" class="px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold hover:opacity-90">Print</a>
        @endif
    </div>

    @if($certificate->cancelled_at)
    <p class="bg-red-50 border border-red-200 text-red-600 rounded-xl px-4 py-3 text-sm">Cancelled {{ $certificate->cancelled_at->format('d M Y') }}{{ $certificate->canceller ? " by {$certificate->canceller->name}" : '' }}: {{ $certificate->cancel_reason }}</p>
    @endif

    <div class="bg-white rounded-xl border border-slate-200 p-6 shadow-sm space-y-4">
        <p class="text-sm leading-relaxed whitespace-pre-line break-words">{{ $certificate->body }}</p>
        <a href="{{ $certificate->checkUrl() }}" target="_blank" class="inline-block text-xs text-primary font-bold hover:underline">See what the QR code shows</a>
    </div>

    @if(!$certificate->cancelled_at)
    <form method="POST" action="{{ route('admin.certificates.cancel', $certificate) }}" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
        @csrf
        <p class="text-xs text-slate-500">If something is wrong, cancel this certificate and issue a new one. Anyone who scans the old one will see that it is not valid.</p>
        <x-field name="cancel_reason" label="Reason" maxlength="255" required />
        <button type="submit" class="px-5 py-2.5 border border-red-300 text-red-600 rounded-xl text-sm font-bold hover:bg-red-50">Cancel Certificate</button>
    </form>
    @endif
</div>
@endsection
