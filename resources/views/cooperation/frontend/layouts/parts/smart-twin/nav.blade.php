{{--
    Main navigation. $scan and $building come from the NavbarComposer, which is bound to this view in
    the ViewServiceProvider.

    Below md the items do not fit next to each other, and the bar opens them under each other instead.
    They are in the page once, so the counters keep polling while the menu is closed; they report the
    unread messages to the button with a nav-unread event.
--}}
@auth
    @php
        $currentRoute = Route::currentRouteName();
        $isFillingForOther = Hoomdossier::user()->isFillingToolForOtherBuilding();

        // Not the scan.redirect route: for a simple scan that controller sends you to the dashboard,
        // which is where you just came from. This is the same resolution the dashboard's own
        // start/continue button uses, so both drop you where you left off.
        $woningdossierUrl = $building instanceof \App\Models\Building
            ? \App\Services\Scans\ScanFlowService::init($scan, $building, $masterInputSource)->resolveInitialUrl()
            : route('cooperation.home');

        $filesUrl = route('cooperation.frontend.tool.simple-scan.my-plan.media', compact('scan'));
    @endphp

    <div class="w-full bg-gray-400 px-5 xl:px-20 relative z-130" x-data="{ menuOpen: false, unread: 0 }"
         x-on:nav-unread="unread = $event.detail" x-on:keydown.escape="menuOpen = false">
        <button type="button" class="nav-toggle" x-on:click="menuOpen = ! menuOpen"
                x-bind:aria-expanded="menuOpen.toString()" aria-expanded="false" aria-controls="main-nav">
            <span class="flex items-center">
                @lang('cooperation/frontend/layouts.nav.menu')
                <span x-cloak x-show="unread > 0 && ! menuOpen" class="nav-badge" x-text="unread > 99 ? '99+' : unread"></span>
            </span>
            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true">
                <path x-show="! menuOpen" d="M4 6h16M4 12h16M4 18h16"/>
                <path x-cloak x-show="menuOpen" d="M6 6l12 12M18 6L6 18"/>
            </svg>
        </button>

        <div id="main-nav" class="nav-items hidden md:flex" x-bind:class="{ 'hidden': ! menuOpen }">
            <div class="nav-group">
                {{-- A user filling in for someone else gets bounced off the dashboard by middleware, so
                     we don't offer it to them. --}}
                @if(! $isFillingForOther)
                    <a href="{{ route('cooperation.home') }}"
                       class="nav-item @if(RouteLogic::inDashboard($currentRoute)) is-active @endif">
                        @lang('cooperation/frontend/layouts.nav.dashboard')
                    </a>
                @endif

                {{-- Left out while a building with both scans still has to pick one on the dashboard. --}}
                @if($showWoningdossier)
                    <a href="{{ $woningdossierUrl }}"
                       class="nav-item @if(RouteLogic::inWoningdossier($currentRoute)) is-active @endif">
                        @lang('cooperation/frontend/layouts.nav.woningdossier')
                    </a>
                @endif

                {{-- The two counted items carry their own permission checks; they differ per item. --}}
                <livewire:cooperation.frontend.layouts.parts.smart-twin.nav-counters :fileUrl="$filesUrl"/>
            </div>

            @if(! $isFillingForOther)
                {{-- No link to switch roles: the logo takes anyone with a management role to the admin
                     index, which shows the role picker when there are several. --}}
                <div class="nav-group">
                    @component('cooperation.layouts.components.dropdown', [
                        'label' => __('cooperation/frontend/layouts.nav.my-account'),
                        'class' => 'nav-item' . (RouteLogic::inMyAccount($currentRoute) ? ' is-active' : ''),
                        'menuClass' => 'nav-dropdown',
                    ])
                        @include('cooperation.frontend.layouts.parts.account-dropdown-items')
                    @endcomponent
                </div>
            @endif
        </div>
    </div>
@endauth
