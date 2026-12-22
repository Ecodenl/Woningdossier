<div x-data
     @unless($updated) wire:poll.10s="check" @endunless
     x-on:visibilitychange.document="if (document.visibilityState === 'visible') { $wire.check(); }">
    @if($updated)
        {{-- Reloads straight away, unless a modal is open (the same check modal.js makes): its input
             would be lost. Then the notice stays, and the button is for when they are done. --}}
        <div x-data
             x-init="if (! document.querySelector(@js('.modal-container:not([style="display: none;"])'))) { window.location.href = @js($woonplanUrl); }">
            @component('cooperation.layouts.components.alert', ['color' => 'blue', 'withBackground' => true, 'dismissible' => false])
                <h5 class="heading-5">@lang('cooperation/frontend/tool.my-plan.smarttwin-import.updated.title')</h5>
                <p>@lang('cooperation/frontend/tool.my-plan.smarttwin-import.updated.text')</p>
                <a href="{{ $woonplanUrl }}" class="btn btn-purple mt-3">
                    @lang('cooperation/frontend/tool.my-plan.smarttwin-import.updated.reload')
                </a>
            @endcomponent
        </div>
    @elseif($processing && $planShown)
        @component('cooperation.layouts.components.alert', ['color' => 'blue', 'withBackground' => true, 'dismissible' => false])
            <h5 class="heading-5">@lang('cooperation/frontend/tool.my-plan.smarttwin-import.processing.title')</h5>
            <p>@lang('cooperation/frontend/tool.my-plan.smarttwin-import.processing.text')</p>
        @endcomponent
    @endif
</div>
