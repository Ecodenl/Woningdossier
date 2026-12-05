{{--
    The name of a part or installation on "Gegevens woning bekijken", with the triangle that opens its
    lines (H8) and a label when a measure on it was carried out (S6d). Inside a tbody with x-data "open".
--}}
@php
    $lang = 'cooperation/frontend/tool.my-plan.house-data';
@endphp
<div class="flex items-center justify-between">
    <span class="flex items-center">
        @lang("{$lang}.parts.{$part}")
        @if($executed)
            <span class="ml-2 px-2 rounded-full text-xs font-normal text-white bg-green">@lang("{$lang}.executed-badge")</span>
        @endif
    </span>
    @if($expandable)
        <button type="button" class="ml-4" x-on:click="open = ! open" x-bind:aria-expanded="open.toString()"
                title="@lang("{$lang}.toggle")" aria-label="@lang("{$lang}.toggle")">
            <i class="icon-xs icon-arrow-down transform" x-bind:class="open ? 'rotate-180' : ''"></i>
        </button>
    @endif
</div>
