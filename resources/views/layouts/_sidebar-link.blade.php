<a href="{{ route($item['route']) }}" @if($item['active']) aria-current="page" @endif
   class="flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors
          {{ $item['active'] ? 'bg-white/15 text-white' : 'text-white/70 hover:text-white hover:bg-white/10' }}">
    <span class="material-symbols-outlined flex-shrink-0 {{ $item['active'] ? 'fill-icon' : '' }}">{{ $item['icon'] }}</span>
    <span class="sidebar-label truncate">{{ $item['label'] }}</span>
    @if($item['active'])
    <span class="ml-auto size-1.5 rounded-full bg-white flex-shrink-0"></span>
    @endif
</a>
