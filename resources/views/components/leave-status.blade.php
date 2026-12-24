@props(['request'])
@php $color = ['pending' => 'text-amber-700', 'approved' => 'text-emerald-700', 'rejected' => 'text-red-600', 'cancelled' => 'text-slate-500'][$request->status]; @endphp
<span class="font-bold {{ $color }}">{{ \App\Models\LeaveRequest::STATUSES[$request->status] }}</span>
@if($request->decision_note)<span class="block text-xs text-slate-500">{{ $request->decision_note }}</span>@endif
