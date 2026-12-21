{{-- Renders nothing: it only watches. A Livewire component needs one root element all the same. --}}
<div wire:poll.10s="check"
     x-data
     x-on:visibilitychange.document="if (document.visibilityState === 'visible') { $wire.check(); }"></div>
