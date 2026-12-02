@php
// sort the incoming collection based on input source order
if (is_array($userInputValues)) {
    $userInputValues = collect($userInputValues);
}
$userInputValues = $userInputValues->sortBy(function ($a) {
    return $a->inputSource->order;
})
@endphp
@foreach($userInputValues as $userInputValue)
    @php
    // simple check if the user input column has dots, if it does it means we have to get a array from the row so we use the array_get method
    if (false !== strpos($userInputColumn, '.')) {
        $value = Arr::get($userInputValue, $userInputColumn);
    } else {
        $value = $userInputValue->$userInputColumn;
    }
@endphp
    @if(!is_null($value))
        @if(isset($needsFormat) && $needsFormat == true)
            @php
$decimals = $decimals ?? 1
@endphp
            <li class="change-input-value" x-on:click="changeOption($el)"
                data-input-value="{{\App\Helpers\NumberFormatter::format($value, $decimals)}}"
                data-input-source-short="{{$userInputValue->inputSource->short}}">
                {{$userInputValue->getInputSourceName()}}: {{\App\Helpers\NumberFormatter::format($value, $decimals)}}
            </li>
        @else
            <li class="change-input-value" x-on:click="changeOption($el)"
                data-input-value="{{$value}}"
                data-input-source-short="{{$userInputValue->inputSource->short}}">
                {{$userInputValue->getInputSourceName()}}: {{$value}}
            </li>
        @endif
    @endif
@endforeach