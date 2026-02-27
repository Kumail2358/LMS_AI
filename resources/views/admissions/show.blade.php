@extends('layouts.app')
@section('title', 'Application — ' . $admission->application_number)

@section('content')
<div class="space-y-6">
    {{-- Back + header --}}
    <div class="flex items-center gap-4">
        <a href="{{ route('admin.admissions') }}" class="p-2 hover:bg-slate-100 rounded-xl text-slate-500 hover:text-primary transition-colors">
            <span class="material-symbols-outlined" style="font-size:20px">arrow_back</span>
        </a>
        <div>
            <h2 class="text-xl font-black text-slate-900">Application #{{ $admission->application_number }}</h2>
            <p class="text-sm text-slate-500">Submitted {{ $admission->created_at->format('M d, Y g:i A') }}</p>
        </div>
        @php
        $badge = ['pending'=>'bg-amber-50 text-amber-700 border-amber-200','approved'=>'bg-emerald-50 text-emerald-700 border-emerald-200','rejected'=>'bg-red-50 text-red-700 border-red-200','enrolled'=>'bg-blue-50 text-blue-700 border-blue-200'][$admission->status] ?? 'bg-slate-100 text-slate-700 border-slate-200';
        @endphp
        <span class="ml-auto px-3 py-1.5 rounded-full text-xs font-bold border {{ $badge }} capitalize">{{ $admission->status }}</span>
    </div>

    <div class="grid md:grid-cols-2 gap-6">
        {{-- Student info --}}
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
            <h3 class="font-bold text-slate-900 border-b border-slate-100 pb-3">Student Information</h3>
            @php
            $fields = [
                'Full Name'     => $admission->first_name . ' ' . $admission->last_name,
                'Email'         => $admission->email,
                'Phone'         => $admission->phone ?? '—',
                'Date of Birth' => $admission->date_of_birth?->format('M d, Y') ?? '—',
                'Gender'        => ucfirst($admission->gender ?? '—'),
                'Grade Level'   => $admission->gradeLevel?->name ?? '—',
            ];
            @endphp
            @foreach($fields as $label => $value)
            <div class="flex items-start justify-between gap-4">
                <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">{{ $label }}</span>
                <span class="text-sm font-semibold text-slate-900 text-right">{{ $value }}</span>
            </div>
            @endforeach
        </div>

        {{-- Guardian info --}}
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm space-y-4">
            <h3 class="font-bold text-slate-900 border-b border-slate-100 pb-3">Guardian Information</h3>
            @php
            $gfields = [
                'Name'         => $admission->guardian_first_name . ' ' . $admission->guardian_last_name,
                'Relationship' => ucfirst($admission->guardian_relationship ?? '—'),
                'Email'        => $admission->guardian_email ?? '—',
                'Phone'        => $admission->guardian_phone ?? '—',
                'Address'      => $admission->address ?? '—',
            ];
            @endphp
            @foreach($gfields as $label => $value)
            <div class="flex items-start justify-between gap-4">
                <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">{{ $label }}</span>
                <span class="text-sm font-semibold text-slate-900 text-right">{{ $value }}</span>
            </div>
            @endforeach
        </div>

        {{-- Documents --}}
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <h3 class="font-bold text-slate-900 border-b border-slate-100 pb-3 mb-4">Uploaded Documents</h3>
            @forelse($admission->documents as $doc)
            <div class="flex items-center gap-3 p-3 rounded-lg border border-slate-100 mb-2">
                <span class="material-symbols-outlined text-primary" style="font-size:18px">description</span>
                <div class="flex-1">
                    <p class="text-sm font-semibold text-slate-900">{{ ucwords(str_replace('_', ' ', $doc->document_type)) }}</p>
                    <p class="text-xs text-slate-500">{{ $doc->original_name }}</p>
                </div>
                <a href="{{ asset('storage/' . $doc->file_path) }}" target="_blank"
                   class="text-xs text-primary font-bold hover:underline">View</a>
            </div>
            @empty
            <p class="text-sm text-slate-400">No documents uploaded.</p>
            @endforelse
        </div>

        {{-- Admin action --}}
        @if($admission->status === 'pending')
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <h3 class="font-bold text-slate-900 border-b border-slate-100 pb-3 mb-4">Review Decision</h3>
            <form method="POST" action="{{ route('admin.admissions.status', $admission) }}" class="space-y-4">
                @csrf
                @method('PATCH')
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1.5 uppercase tracking-wider">Reviewer Notes</label>
                    <textarea name="reviewer_notes" rows="3"
                              class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-sm focus:ring-2 focus:ring-primary outline-none resize-none"
                              placeholder="Optional internal notes...">{{ old('reviewer_notes') }}</textarea>
                </div>
                <div class="flex gap-3">
                    <button type="submit" name="status" value="rejected"
                            class="flex-1 py-3 border border-red-300 text-red-600 rounded-xl font-bold text-sm hover:bg-red-50 transition-colors">
                        Reject
                    </button>
                    <button type="submit" name="status" value="approved"
                            class="flex-1 py-3 bg-emerald-600 text-white rounded-xl font-bold text-sm hover:bg-emerald-700 transition-colors shadow-lg shadow-emerald-600/20">
                        Approve
                    </button>
                </div>
            </form>
        </div>
        @elseif($admission->status === 'approved')
        <div class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm">
            <h3 class="font-bold text-slate-900 border-b border-slate-100 pb-3 mb-4">Enroll Student</h3>
            <p class="text-sm text-slate-600 mb-4">Approved — create the student account and enroll them in the system.</p>
            <form method="POST" action="{{ route('admin.admissions.enroll', $admission) }}">
                @csrf
                <button type="submit" class="w-full py-3 bg-primary text-white rounded-xl font-bold text-sm shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity flex items-center justify-center gap-2">
                    <span class="material-symbols-outlined" style="font-size:18px">how_to_reg</span> Enroll Student
                </button>
            </form>
        </div>
        @endif
    </div>
</div>
@endsection
