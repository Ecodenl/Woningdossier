@extends('cooperation.layouts.app')

@section('main')
    <div class="w-full min-h-screen flex justify-center items-center flex-col py-20">
        <div class="bg-white rounded-3xl p-20 text-center space-y-10">
            @include('cooperation.frontend.layouts.parts.logo')
            <h1 class="heading-1">
                {{ __('cooperation/auth/verify.heading') }}
            </h1>
            @session('resent')
                @component('cooperation.layouts.components.alert', ['color' => 'green'])
                    {{ __('cooperation/auth/verify.resent') }}
                @endcomponent
            @endsession
            @session('status')
                @component('cooperation.layouts.components.alert', ['color' => 'green'])
                    {{ __($value) }}
                @endcomponent
            @endsession
            <div class="as-text">
                {{ __('cooperation/auth/verify.body') }}
                <form method="POST" id="resend-form" class="inline"
                      action="{{ route('cooperation.auth.verification.send') }}">
                    @csrf
                    <button class="as-link">
                        {{ __('cooperation/auth/verify.do-it') }}
                    </button>
                </form>
            </div>
            <button class="btn btn-outline-purple" id="reload-page">
                {{ __('cooperation/auth/verify.reload-page') }}
            </button>

            <p>
                @if(\Illuminate\Support\Facades\Auth::check())
                    @include('cooperation.layouts.parts.logout')
                @else
                    <a href="{{ route('cooperation.auth.login') }}">
                        {{ __('auth.login.form.header') }}
                    </a>
                    <br><br>
                    {{ __('auth.login.no-account') }}
                    <a href="{{ CooperationSettingHelper::getSettingValue($cooperation, CooperationSettingHelper::SHORT_REGISTER_URL, route('cooperation.register')) }}">
                        {{ __('auth.register.form.header') }}
                    </a>
                @endif
            </p>
        </div>
    </div>
@endsection

@push('js')
    <script type="module" nonce="{{ $cspNonce }}">
        document.addEventListener('DOMContentLoaded', function(e) {
            document.getElementById('reload-page').addEventListener('click', () => location.reload());
        });
    </script>
@endpush