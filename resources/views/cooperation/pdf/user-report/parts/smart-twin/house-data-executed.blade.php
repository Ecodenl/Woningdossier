{{-- The measures carried out on a part, with date and description (S6d). --}}
@foreach($executed as $measure)
    <p>
        @lang('cooperation/frontend/tool.my-plan.house-data.executed', ['measure' => $measure['measure'], 'date' => $measure['date']->format('d-m-Y')])
        @if(! empty($measure['description']))
            &ndash; {{ $measure['description'] }}
        @endif
    </p>
@endforeach
