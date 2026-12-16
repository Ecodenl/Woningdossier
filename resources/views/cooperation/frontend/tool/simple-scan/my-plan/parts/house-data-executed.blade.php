{{--
    The measures carried out on a part, with date and description, among the lines the triangle
    opens (S6d). Inside a tbody with x-data "open".
--}}
@foreach($executed as $measure)
    <tr class="bg-gray bg-opacity-50" x-show="open" style="display: none;">
        <td></td>
        <td colspan="{{ $colspan }}" class="text-green">
            <span class="flex items-center">
                <i class="icon-sm icon-check-circle-dark mr-2"></i>
                <span>
                    @lang('cooperation/frontend/tool.my-plan.house-data.executed', ['measure' => $measure['measure'], 'date' => $measure['date']->translatedFormat('j F Y')])
                    @if(! empty($measure['description']))
                        &ndash; {{ $measure['description'] }}
                    @endif
                </span>
            </span>
        </td>
    </tr>
@endforeach
