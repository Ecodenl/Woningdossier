@extends('cooperation.layouts.app')

@section('main')
    <div class="w-full min-h-screen flex justify-center items-center flex-col py-20">
        <div class="bg-white rounded-3xl p-20 text-center space-y-10">
            @include('cooperation.frontend.layouts.parts.logo')
            <h1 class="heading-1">
                {{ __('auth.reset.form.header') }}
            </h1>
            @session('token_invalid')
                @component('cooperation.layouts.components.alert', ['color' => 'red'])
                    {!! $value !!}
                @endcomponent
            @else
                <form class="w-full flex flex-wrap justify-center" method="POST"
                      action="{{ route('cooperation.auth.password.update') }}">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    @component('cooperation.frontend.layouts.components.form-group', [
                        'withInputSource' => false,
                        'class' => 'w-full',
                        'inputName' => 'email',
                        'id' => 'email',
                    ])
                        <input class="form-input" type="text" name="email" id="email"
                               value="{{ old('email', request()->input('email')) }}"
                               placeholder="{{ __('auth.register.form.email') }}">
                        <i class="icon-sm icon-mail-green absolute right-6 top-5/20"></i>
                    @endcomponent
                    @component('cooperation.frontend.layouts.components.form-group', [
                        'withInputSource' => false,
                        'class' => 'w-full -mt-5',
                        'inputName' => 'password',
                        'id' => 'password',
                    ])
                        <div class="flex w-full" x-data="{showPass: false}">
                            <input class="form-input" type="password" name="password" id="password"
                                   placeholder="{{ __('auth.register.form.new-password') }}" x-ref="password-input">
                            <i class="icon-sm icon-show absolute right-6 top-5/20 cursor-pointer" x-show="showPass === false"
                               x-on:click="showPass = true; $refs['password-input'].type = 'text'"></i>
                            <i class="icon-sm icon-hide absolute right-6 top-5/20 cursor-pointer" x-show="showPass === true"
                               x-on:click="showPass = false; $refs['password-input'].type = 'password'"></i>
                        </div>
                    @endcomponent
                    @component('cooperation.frontend.layouts.components.form-group', [
                        'withInputSource' => false,
                        'class' => 'w-full -mt-5',
                        'inputName' => 'password_confirmation',
                        'id' => 'password-confirmation',
                    ])
                        <input class="form-input" type="password" name="password_confirmation" id="password-confirmation"
                               placeholder="{{ __('auth.register.form.new-password-confirmation') }}">
                    @endcomponent
                    <button class="btn btn-purple w-full mt-6">
                        {{ __('auth.reset.form.set-password') }}
                    </button>
                </form>
            @endsession
            <p>
                <a href="{{ route('cooperation.auth.login') }}">
                    {{ __('auth.login.form.header') }}
                </a>
                <br>
                <a href="{{ route('cooperation.auth.password.request.index') }}">
                    {{ __('auth.reset.request-new-link') }}
                </a>
                <br><br>
                {{ __('auth.login.no-account') }}
                <a href="{{ CooperationSettingHelper::getSettingValue($cooperation, CooperationSettingHelper::SHORT_REGISTER_URL, route('cooperation.register')) }}">
                    {{ __('auth.register.form.header') }}
                </a>
            </p>
        </div>
    </div>
@endsection