@component('cooperation.pdf.user-report.components.new-page', ['id' => 'info-page'])
    @if($userCooperation->getCountry()->supportsApi(\App\Enums\ApiImplementation::LV_BAG))
        <div class="group">
            <h2>
                {{ strip_tags(__('pdf/user-report.pages.info-page.subsidy.title')) }}
            </h2>
            @empty($subsidyRegulations)
                <p>
                    {{ __('pdf/user-report.pages.info-page.subsidy.none-available') }}
                </p>
            @else
                <p>
                    {{ __('pdf/user-report.pages.info-page.subsidy.available-for') }}
                </p>
                @foreach($subsidyRegulations as $regulation)
                    <div class="group">
                        <div class="row">
                            <h5>
                                {{ $regulation['Title'] }}
                            </h5>
                        </div>
                        <div class="row">
                            <p>
                                {{ implode(', ', $regulation['advisable_names']) }}
                            </p>
                        </div>
                    </div>
                @endforeach
            @endempty
            <p class="pt-2">
                {{ __('pdf/user-report.pages.info-page.subsidy.text') }}
            </p>
        </div>
    @endif

    <div class="group">
        <h2>
            {{ __('pdf/user-report.pages.info-page.calculations-are-indicative.title') }}
        </h2>
        <p>
            {{ __('pdf/user-report.pages.info-page.calculations-are-indicative.text') }}
        </p>
    </div>
    <div class="group">
        <h2>
            {{ __('pdf/user-report.pages.info-page.more-info.title') }}
        </h2>
        <p>
            {{ __('pdf/user-report.pages.info-page.more-info.text', ['cooperation' => $userCooperation->name]) }}
            @if(! empty($userCooperation->website_url))
                {{ __('pdf/user-report.pages.info-page.more-info.website', ['url' => "<a href='{$userCooperation->website_url}' rel='nofollow' target='_blank'>{$userCooperation->website_url}</a>"]) }}
            @endif
        </p>
    </div>
@endcomponent