@extends('layouts.app')
@section('title', 'Offline Work')

{{-- Everything here is drawn by resources/js/offline/page.js from what the device keeps, because this page also opens without internet. --}}
@section('content')
<div id="offline" data-campuses="{{ $campuses->map(fn ($campus) => ['id' => $campus->id, 'name' => $campus->name])->toJson() }}" data-look="{{ route('admin.fees.offline', ['show' => 'look']) }}">
    <p class="bg-white rounded-xl border border-slate-200 p-12 text-center text-slate-500">Opening…</p>
</div>
@endsection

@push('scripts')
@vite('resources/js/offline/page.js')
@endpush
