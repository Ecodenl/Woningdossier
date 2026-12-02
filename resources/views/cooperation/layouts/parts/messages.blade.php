<div class="w-full relative z-100 flex flex-wrap justify-center {{$class ?? ''}}">
    @session('success')
        @component('cooperation.layouts.components.alert', ['color' => 'green'])
            {{ $value }}
        @endcomponent
    @endsession
    @session('warning')
        @component('cooperation.layouts.components.alert', ['color' => 'yellow'])
            {{ $value }}
        @endcomponent
    @endsession
    @if($errors->any())
        @component('cooperation.layouts.components.alert', ['color' => 'red'])
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{!! $error !!}</li>
                @endforeach
            </ul>
        @endcomponent
    @endif
</div>