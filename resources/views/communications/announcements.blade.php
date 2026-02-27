@extends('layouts.app')
@section('title', 'Announcements')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between flex-wrap gap-3">
        <h2 class="text-xl font-black text-slate-900">Announcements</h2>
        @if(auth()->user()->isAdmin() || auth()->user()->isTeacher())
        <a href="{{ route('announcements.create') }}"
           class="flex items-center gap-2 px-5 py-2.5 bg-primary text-white rounded-xl text-sm font-bold shadow-lg shadow-primary/30 hover:opacity-90 transition-opacity">
            <span class="material-symbols-outlined" style="font-size:16px">add</span> New Announcement
        </a>
        @endif
    </div>

    {{-- Filter tabs --}}
    <div class="flex gap-2 flex-wrap">
        @foreach(['all','urgent','high','normal','low'] as $p)
        <a href="{{ route('communications.announcements', ['priority' => $p]) }}"
           class="px-4 py-2 rounded-xl text-sm font-bold transition-colors {{ request('priority', 'all') == $p ? 'bg-primary text-white' : 'bg-white border border-slate-200 text-slate-600 hover:border-primary hover:text-primary' }}">
            {{ ucfirst($p) }}
        </a>
        @endforeach
    </div>

    {{-- Announcements list --}}
    <div class="space-y-3">
        @forelse($announcements as $ann)
        @php
        $pColors = ['urgent'=>['bg'=>'bg-red-50','border'=>'border-red-200','badge'=>'bg-red-100 text-red-700','icon'=>'text-red-600'],'high'=>['bg'=>'bg-orange-50','border'=>'border-orange-200','badge'=>'bg-orange-100 text-orange-700','icon'=>'text-orange-600'],'normal'=>['bg'=>'bg-white','border'=>'border-slate-200','badge'=>'bg-primary/10 text-primary','icon'=>'text-primary/60'],'low'=>['bg'=>'bg-white','border'=>'border-slate-100','badge'=>'bg-slate-100 text-slate-600','icon'=>'text-slate-400']];
        $pc = $pColors[$ann->priority] ?? $pColors['normal'];
        @endphp
        <a href="{{ route('communications.announcements.show', $ann) }}"
           class="block {{ $pc['bg'] }} rounded-xl border {{ $pc['border'] }} p-5 shadow-sm hover:shadow-md transition-all">
            <div class="flex items-start gap-4">
                <div class="size-10 rounded-xl bg-white border {{ $pc['border'] }} flex items-center justify-center flex-shrink-0">
                    <span class="material-symbols-outlined {{ $pc['icon'] }}" style="font-size:20px">campaign</span>
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2 flex-wrap mb-1">
                        <span class="px-2 py-0.5 text-[10px] font-black uppercase rounded {{ $pc['badge'] }}">{{ $ann->priority }}</span>
                        <span class="text-[10px] text-slate-400 uppercase font-bold">{{ $ann->audience }}</span>
                        @if($ann->category)
                        <span class="text-[10px] text-slate-400 uppercase font-bold">• {{ $ann->category }}</span>
                        @endif
                    </div>
                    <h3 class="font-bold text-slate-900 truncate">{{ $ann->title }}</h3>
                    <p class="text-sm text-slate-600 mt-1 line-clamp-2">{{ $ann->content }}</p>
                    <div class="flex items-center gap-3 mt-2 text-xs text-slate-400">
                        <span>{{ $ann->author->name ?? 'System' }}</span>
                        <span>•</span>
                        <span>{{ $ann->published_at?->diffForHumans() }}</span>
                    </div>
                </div>
            </div>
        </a>
        @empty
        <div class="bg-white rounded-xl border border-slate-200 p-12 text-center">
            <span class="material-symbols-outlined text-slate-300" style="font-size:48px">campaign</span>
            <p class="text-slate-500 mt-2">No announcements yet.</p>
        </div>
        @endforelse
    </div>

    @if($announcements instanceof \Illuminate\Pagination\LengthAwarePaginator)
    <div>{{ $announcements->withQueryString()->links() }}</div>
    @endif
</div>
@endsection
