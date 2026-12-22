<div x-data
     @unless($updated) wire:poll.10s="check" @endunless
     x-on:visibilitychange.document="if (document.visibilityState === 'visible') { $wire.check(); }">
    @if($updated)
        {{-- Reloads straight away, unless a modal is open: its input would be lost. Then the notice
             stays, and the button is for when they are done.

             Open is what the modal says (its Alpine state), not whether it is hidden yet. Hiding waits
             for its leave transition, which runs on requestAnimationFrame: paused while the tab is in
             the background. The hand-off modal ("Maatregelpakket aanpassen") closes just as SmartTwin
             opens in a new tab, so it would otherwise count as open until this tab is back in view.

             Tried again when the tab comes back into view, in case it was not quite closed then. --}}
        <div x-data="{
                 reload() {
                     const modalOpen = [...document.querySelectorAll('.modal-container')]
                         .some((modal) => Alpine.$data(modal).opened === true);

                     if (! modalOpen) {
                         window.location.href = @js($woonplanUrl);
                     }
                 },
             }"
             x-init="reload()"
             x-on:visibilitychange.document="if (document.visibilityState === 'visible') { reload(); }">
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
