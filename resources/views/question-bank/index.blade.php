@extends('layouts.app')
@section('title', 'Question Bank')

@section('content')
<div class="space-y-6">
    <div>
        <h2 class="text-xl font-black text-slate-900">Question Bank</h2>
        <p class="text-sm text-slate-500">Teachers of the same subject and class share one bank, and build quizzes from it.</p>
    </div>
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
        @forelse($banks as $bank)
        <a href="{{ route('question-bank.show', [$bank['subject'], $bank['gradeLevel']]) }}" class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm hover:border-primary">
            <strong class="block text-slate-900">{{ $bank['subject']->name }}, {{ $bank['gradeLevel']->name }}</strong>
            <span class="text-sm text-slate-500">{{ $bank['count'] }} question(s)</span>
        </a>
        @empty
        <p class="col-span-full bg-white rounded-xl border border-slate-200 p-8 text-center text-slate-500">No courses this term.</p>
        @endforelse
    </div>
</div>
@endsection
