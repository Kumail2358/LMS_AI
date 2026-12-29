{{-- The rubber stamp on a bill that is fully paid. Styled in place, because the print pages do not load the site's styles. Expects $invoice or $stamp. --}}
@php $stamp ??= $invoice->stamp(); @endphp
@if($stamp)
<div style="text-align:center;padding:16px 0">
    <span style="display:inline-block;transform:rotate(-8deg);padding:4px 20px;border:4px double #047857;border-radius:8px;color:#047857;font-size:30px;line-height:1.2;font-weight:900;letter-spacing:.15em">{{ $stamp }}</span>
</div>
@endif
