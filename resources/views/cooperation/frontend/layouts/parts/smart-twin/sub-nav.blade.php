{{-- $items is assembled by the SmartTwinSubNavComposer, bound to this view in the ViewServiceProvider.
     Two columns on a small screen, so every step stays in sight. --}}
<div class="grid grid-cols-2 sm:flex sm:flex-row sm:flex-wrap items-center gap-x-8 xl:gap-x-12 gap-y-5 w-full bg-gray-500 px-5 xl:px-20 py-5 relative z-120">
    @foreach($items as $item)
        <a href="{{ $item['url'] }}" class="sub-nav-item is-{{ $item['state'] }}">
            {{ $item['label'] }}
        </a>
    @endforeach
</div>
