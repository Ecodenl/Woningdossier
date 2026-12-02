{{-- Nav bar --}}
<div class="flex flex-wrap flex-row justify-between items-center w-full bg-white h-12 px-5 xl:px-20 relative z-150 shadow-lg">
    @php $building = \App\Helpers\HoomdossierSession::getBuilding(true); @endphp
    <div class="flex flex-row flex-wrap justify-between items-center space-x-4">
        {{-- TODO: Check if this should be interchangable per cooperation --}}
        <a href="{{ route('cooperation.welcome') }}">
            <i class="icon-hoomdossier"></i>
        </a>
        @auth
            @if (Auth::check() && Hoomdossier::user()->isFillingToolForOtherBuilding())
                <a href="{{route('cooperation.admin.stop-session')}}" class="btn btn-yellow">
                    {{ __('cooperation/frontend/layouts.navbar.stop-session') }}
                </a>
            @endif
            {{-- only show the "back to cooperation button when the user is an admin without resident role AND we're on the settings page AND there's only one --}}
            @if(Auth::check() && Hoomdossier::user()->can('access-admin') && ! Hoomdossier::user()->hasRole('resident') && Hoomdossier::user()->getRoleNames()->count() <= 1 && ! Hoomdossier::user()->isFillingToolForOtherBuilding())
                <a href="{{ route('cooperation.admin.index') }}" class="btn btn-green">
                    {{ __('cooperation/frontend/layouts.navbar.back-to-cooperation') }}
                </a>
            @endif

            @if(Hoomdossier::user()->isFillingToolForOtherBuilding())
                <p class="btn btn-purple">
                    Woning: {{$building->user->getFullName()}} - {{"{$building->postal_code} - {$building->number} {$building->extension}"}}
                </p>
            @endif
        @endauth
        @if(App::environment() == 'local') {{-- currently only for local development --}}
            @if(count(config('hoomdossier.supported_locales')) > 1)
                @component('cooperation.layouts.components.dropdown', [
                    'label' => __('default.language'),
                    'class' => 'in-text',
                ])
                    @foreach(config('hoomdossier.supported_locales') as $locale)
                        @if(app()->getLocale() != $locale)
                            <li>
                                <a href="{{ route('cooperation.switch-language', ['cooperation' => $cooperation, 'locale' => $locale]) }}"
                                   class="in-text">
                                    {{ __('default.languages.'. $locale) }}
                                </a>
                            </li>
                        @endif
                    @endforeach
                @endcomponent
            @endif
            @auth
                @component('cooperation.layouts.components.dropdown', [
                    'label' => __('cooperation/frontend/layouts.navbar.input-source'),
                    'class' => 'in-text',
                ])
                    {{-- TODO: Is this still relevant / useful? --}}
                    @foreach($inputSources as $inputSource)
                        @if(\App\Models\BuildingFeature::withoutGlobalScope(\App\Scopes\GetValueScope::class)->where('input_source_id', $inputSource->id)->first() instanceof \App\Models\BuildingFeature)
                            <li>
                                <a href="{{ route('cooperation.input-source.change-input-source-value', ['cooperation' => $cooperation, 'input_source_value_id' => $inputSource->id]) }}"
                                   class="in-text">
                                    {{$inputSource->name}}
                                </a>
                            </li>
                        @endif
                    @endforeach
                @endcomponent
            @endauth
        @endif
    </div>
    <div class="flex flex-row justify-end items-center space-x-4">
        @if(Auth::check() && Hoomdossier::user()->hasRoleAndIsCurrentRole('resident'))
            @if (! Hoomdossier::user()->isFillingToolForOtherBuilding())
                <p>
                    <a href="{{ route('cooperation.home') }}">
                        {{ __('default.start') }}
                    </a>
                </p>
            @endif
{{--            <p>--}}
{{--                <a class="text-blue" href="{{ route('cooperation.tool.ventilation.index') }}">--}}
{{--                    {{ __('cooperation/frontend/layouts.navbar.advise') }}--}}
{{--                </a>--}}
{{--            </p>--}}
        @endif

        @auth
            @include('cooperation.layouts.parts.role-switcher')

            <div>
                <a href="{{ route('cooperation.frontend.tool.simple-scan.my-regulations.index', compact('scan')) }}"
                   class="flex flex-wrap justify-center items-center">
                    <i class="icon-md icon-euro"></i>
                </a>
            </div>

            <livewire:cooperation.frontend.layouts.parts.alerts :building="$building"
                                                                :inputSource="$masterInputSource"/>
            @can('viewAny', \App\Models\PrivateMessage::class)
                <livewire:cooperation.frontend.layouts.parts.messages/>
            @endauth

            {{-- Keep local for ease of use --}}
            @env('local')
{{--                @if($building instanceof \App\Models\Building && $building->hasCompletedScan(Scan::quick(), $masterInputSource))--}}
                    @component('cooperation.layouts.components.dropdown', ['label' => '<i class="icon-md icon-check-circle"></i>'])
                        {{-- Loaded in NavbarComposer --}}
                        @foreach($expertSteps as $expertStep)
                            @if(! in_array($expertStep->short, ['high-efficiency-boiler', 'heater', 'heat-pump']))
                                <li>
                                    <a href="{{ route("cooperation.frontend.tool.expert-scan.index", ['cooperation' => $cooperation, 'step' => $expertStep]) }}"
                                       class="in-text">
                                        <img src="{{ asset("images/icons/{$expertStep->slug}.png") }}"
                                             alt="{{ $expertStep->name }}" class="rounded-1/2 inline-block h-8 w-8">
                                        {{ $expertStep->name }}
                                    </a>
                                </li>
                            @endif
                        @endforeach
                    @endcomponent
{{--                @endif--}}
            @endenv

            @component('cooperation.layouts.components.dropdown', ['label' => '<i class="icon-md icon-info"></i>'])
                {{-- Loaded in NavbarComposer --}}
                @foreach($scan->steps as $step)
                    @php $subStep = $step->subSteps->sortByDesc('order')->first(); @endphp
                    <li>
                        <a href="{{ route("cooperation.frontend.tool.simple-scan.index", compact('cooperation', 'scan', 'step', 'subStep')) }}"
                           class="in-text">
                            {{ $subStep->name }}
                        </a>
                    </li>
                @endforeach
            @endcomponent

            @env('local')
                <div>
                    <a href="{{ route('cooperation.frontend.tool.simple-scan.my-plan.index', compact('scan')) }}"
                       class="flex flex-wrap justify-center items-center">
                        <i class="icon-md icon-house"></i>
                    </a>
                </div>
            @endenv

            @can('viewAny', [\App\Models\Media::class, \App\Helpers\HoomdossierSession::getInputSource(true), $building])
                <div>
                    <a href="{{ route('cooperation.frontend.tool.simple-scan.my-plan.media', compact('scan')) }}"
                       class="flex flex-wrap justify-center items-center">
                        <i class="icon-md icon-document"></i>
                    </a>
                </div>
            @endcan

            @if(! Hoomdossier::user()->isFillingToolForOtherBuilding())
                @component('cooperation.layouts.components.dropdown', ['label' => '<i class="icon-md icon-account-circle"></i>'])
                    <li>
                        <a href="{{ route('cooperation.my-account.index', compact('cooperation')) }}"
                           class="in-text">
                            {{ __('woningdossier.cooperation.navbar.my-account') }}
                        </a>

                        @env('local')
                            <p>
                                B: {{ $building->id }}
                                <br>
                                U: {{ $building->user->id }}
                            </p>
                        @endenv
                    </li>
                    <li>
                        <a href="{{ route('cooperation.my-account.two-factor-authentication.index', compact('cooperation')) }}"
                           class="in-text">
                            {{ __('woningdossier.cooperation.navbar.two-factor-authentication') }}
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('cooperation.privacy.index', compact('cooperation')) }}"
                           class="in-text">
                            {{ __('woningdossier.cooperation.navbar.privacy') }}
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('cooperation.disclaimer.index', compact('cooperation')) }}"
                           class="in-text">
                            {{ __('woningdossier.cooperation.navbar.disclaimer') }}
                        </a>
                    </li>
                    <li>
                        <a href="{{ route('cooperation.frontend.help.index', compact('cooperation')) }}"
                           class="in-text">
                            {{ __('woningdossier.cooperation.navbar.help') }}
                        </a>
                    </li>
{{--                    <li>--}}
{{--                        <a href="{{ route('cooperation.my-account.cooperations.index', ['cooperation' => $cooperation->slug]) }}"--}}
{{--                           class="in-text">--}}
{{--                            {{ __('my-account.cooperations.form.header') }}--}}
{{--                        </a>--}}
{{--                    </li>--}}
                    <li>
                        @include('cooperation.layouts.parts.logout')
                    </li>
                    <li>
                        <span class="float-right" style="padding-right:.5em;line-height:100%;">
                            <small>
                                v{{ config('app.version') }}@if(App::environment() != 'production') - {{ App::environment() }}@endif
                            </small>
                        </span>
                    </li>
                @endcomponent
            @endif
        @endif
    </div>
</div>