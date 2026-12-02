@extends('cooperation.layouts.app')

@section('main')
    <div class="w-full min-h-screen flex justify-center items-center flex-col py-20">
        <div class="bg-white rounded-3xl p-20 text-center space-y-10">
            @include('cooperation.frontend.layouts.parts.logo')
            <h1 class="heading-1">
                {{ __('auth.confirm-password.title') }}
            </h1>
            @session('verified')
                @component('cooperation.layouts.components.alert', ['color' => 'blue-900'])
                    {{ __('cooperation/auth/verify.success-log-in') }}
                @endcomponent
            @endsession
            @session('success')
                @component('cooperation.layouts.components.alert', ['color' => 'blue-900'])
                    {{$value}}
                @endcomponent
            @endsession
            @session('status')
                @component('cooperation.layouts.components.alert', ['color' => 'green'])
                    {{ $value }}
                @endcomponent
            @endsession
            @error('cooperation')
                @component('cooperation.layouts.components.alert', ['color' => 'red'])
                    @foreach($errors->get('cooperation') as $message)
                        {{ $message }}
                    @endforeach
                @endcomponent
            @enderror


            <div class="grid grid-flow-row auto-rows-max w-full place-items-center gap-y-4 my-2">
                <div class="flex w-full">
                    <form action="{{route('cooperation.auth.password.confirm')}}" method="post">
                        @csrf
                        <div>
                            @component('cooperation.frontend.layouts.components.form-group', [
                                    'withInputSource' => false,
                                    'class' => 'w-full',
                                    'inputName' => 'password',
                                    'id' => 'password',
                                    'label' => __('auth.confirm-password.password.title')
                                ])
                                <input class="form-input" name="password" type="password" placeholder="{{ __('auth.confirm-password.password.placeholder') }}">
                            @endcomponent
                        </div>
                        <button class="w-full btn btn-purple" type="submit">
                            {{ __("general.confirm") }}
                        </button>

                    </form>
                </div>
            </div>
        </div>
        @include('cooperation.frontend.shared.parts.privacy-disclaimer')
    </div>
@endsection