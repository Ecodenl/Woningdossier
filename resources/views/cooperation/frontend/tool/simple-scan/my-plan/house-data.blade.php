{{--
    "Gegevens woning bekijken": the dwelling as it is now, after SmartTwin's last import, in the
    stuurgroep's design "Huidige toestand": woningkenmerken, energie, bouwkundig and installaties.
    The triangle by a part opens its lines (H8). See App\Services\SmartTwin\HouseData.
--}}
@extends('cooperation.frontend.layouts.tool')

@section('content')
    @php
        /** @var \App\Services\SmartTwin\HouseData $houseData */
        $features = $houseData->features;
        $lang = 'cooperation/frontend/tool.my-plan.house-data';
        $energyIcons = [
            'costs'            => 'icon-euro',
            'gas'              => 'icon-gas',
            'electricity'      => 'icon-electric',
            'production'       => 'icon-solar-panels',
            'warmth'           => 'icon-radiator',
            'co2'              => 'icon-co2',
            'heat-demand'      => 'icon-temperature',
            'heating-standard' => 'icon-wall-insulation-good',
        ];
        $date = fn (\Illuminate\Support\Carbon $date) => $date->translatedFormat('j F Y');
    @endphp

    <div class="w-full space-y-8">
        <div class="w-full flex flex-wrap justify-between items-center">
            <h4 class="heading-4">@lang("{$lang}.title")</h4>
            <a href="{{ route('cooperation.frontend.tool.simple-scan.my-plan.index', compact('scan')) }}" class="btn btn-outline-purple">
                @lang("{$lang}.back")
            </a>
        </div>
        <div>
            <p>@lang("{$lang}.intro")</p>
            @if($houseData->calculatedAt)
                <p class="text-sm text-blue">@lang("{$lang}.according-to", ['date' => $date($houseData->calculatedAt)])</p>
            @endif
        </div>

        <div class="w-full flex flex-wrap -mx-3">
            <div class="w-full md:w-1/2 px-3 mb-8 md:mb-0" id="house-data-characteristics">
                <h5 class="heading-5 mb-2">@lang("{$lang}.characteristics")</h5>
                <dl class="building-facts">
                    @include('cooperation.frontend.dashboard.parts.fact', [
                        'icon' => 'icon-address-house',
                        'label' => __("{$lang}.address"),
                        'value' => $houseData->address,
                    ])
                    @include('cooperation.frontend.dashboard.parts.fact', [
                        'icon' => 'icon-house-dark',
                        'label' => __('home.dashboard.building.type'),
                        'value' => $features?->buildingType?->name ?? $features?->buildingTypeCategory?->name,
                    ])
                    @include('cooperation.frontend.dashboard.parts.fact', [
                        'icon' => 'icon-calendar',
                        'label' => __('home.dashboard.building.build-year'),
                        'value' => $features?->build_year,
                    ])
                    @include('cooperation.frontend.dashboard.parts.fact', [
                        'icon' => 'icon-surface-m2',
                        'label' => __('home.dashboard.building.surface'),
                        'value' => $features?->surface
                            ? \App\Helpers\NumberFormatter::format($features->surface, 0) . ' m²'
                            : null,
                    ])
                    @include('cooperation.frontend.dashboard.parts.fact', [
                        'icon' => 'icon-energy-label',
                        'label' => __('home.dashboard.building.energy-label.official'),
                        'energyLabel' => $features?->energyLabel,
                    ])
                    {{-- Rented or owned, and monument: asked by the dossier itself, only where answered (P5). --}}
                    @foreach($houseData->general as $row)
                        @include('cooperation.frontend.dashboard.parts.fact', [
                            'icon' => 'icon-document',
                            'label' => $row['label'],
                            'value' => $row['answer'],
                        ])
                    @endforeach
                    @if(! is_null($houseData->residents))
                        @include('cooperation.frontend.dashboard.parts.fact', [
                            'icon' => 'icon-person',
                            'label' => __("{$lang}.residents"),
                            'value' => $houseData->residents,
                        ])
                    @endif
                </dl>
            </div>

            <div class="w-full md:w-1/2 px-3" id="house-data-energy">
                <h5 class="heading-5 mb-2">@lang("{$lang}.energy")</h5>
                <dl class="building-facts">
                    @include('cooperation.frontend.dashboard.parts.fact', [
                        'icon' => 'icon-energy-label',
                        'label' => __('home.dashboard.building.energy-label.estimated'),
                        'energyLabel' => $houseData->estimatedEnergyLabel,
                    ])
                    @foreach($houseData->energy as $key => $value)
                        @include('cooperation.frontend.dashboard.parts.fact', [
                            'icon' => $energyIcons[$key],
                            'label' => __("{$lang}.energy-labels.{$key}"),
                            'value' => $value,
                        ])
                    @endforeach
                </dl>
            </div>
        </div>

        <div class="w-full flex flex-wrap -mx-3">
            @if(! empty($houseData->building))
                <div class="w-full xl:w-7/12 px-3 mb-8 xl:mb-0" id="house-data-building">
                    <h5 class="heading-5 mb-2">@lang("{$lang}.building")</h5>
                    <div class="w-full overflow-x-auto">
                        <table class="table fancy-table w-full">
                            <thead>
                                <tr>
                                    <th>@lang("{$lang}.columns.part")</th>
                                    <th>@lang("{$lang}.columns.execution")</th>
                                    <th>@lang("{$lang}.columns.quality")</th>
                                    <th>@lang("{$lang}.columns.area")</th>
                                </tr>
                            </thead>
                            @foreach($houseData->building as $part => $row)
                                <tbody class="border-t border-blue-500/50" x-data="{ open: false }" id="house-data-{{ $part }}">
                                    <tr>
                                        <td class="font-bold">
                                            @include('cooperation.frontend.tool.simple-scan.my-plan.parts.house-data-part', [
                                                'part' => $part,
                                                'expandable' => ! empty($row['lines']) || ! empty($row['executed']),
                                                'executed' => ! empty($row['executed']),
                                            ])
                                        </td>
                                        <td>{{ $row['execution'] ?? '–' }}</td>
                                        <td>{{ $row['quality'] ?? '–' }}</td>
                                        <td>{{ $row['area'] ?? '–' }}</td>
                                    </tr>
                                    @foreach($row['lines'] as $line)
                                        <tr class="bg-gray bg-opacity-50" x-show="open" style="display: none;">
                                            <td class="italic">{{ $line['name'] ?? '' }}</td>
                                            <td class="italic">{{ $line['execution'] ?? '' }}</td>
                                            <td class="italic">{{ $line['quality'] ?? '' }}</td>
                                            <td class="italic">{{ $line['area'] ?? '' }}</td>
                                        </tr>
                                    @endforeach
                                    @include('cooperation.frontend.tool.simple-scan.my-plan.parts.house-data-executed', ['executed' => $row['executed'], 'colspan' => 3])
                                </tbody>
                            @endforeach
                        </table>
                    </div>
                </div>
            @endif

            @if(! empty($houseData->installations))
                <div class="w-full xl:w-5/12 px-3" id="house-data-installations">
                    <h5 class="heading-5 mb-2">@lang("{$lang}.installations")</h5>
                    <div class="w-full overflow-x-auto">
                        <table class="table fancy-table w-full">
                            <thead>
                                <tr>
                                    <th>@lang("{$lang}.columns.installation")</th>
                                    <th>@lang("{$lang}.columns.summary")</th>
                                </tr>
                            </thead>
                            @foreach($houseData->installations as $part => $row)
                                <tbody class="border-t border-blue-500/50" x-data="{ open: false }" id="house-data-{{ $part }}">
                                    <tr>
                                        <td class="font-bold">
                                            @include('cooperation.frontend.tool.simple-scan.my-plan.parts.house-data-part', [
                                                'part' => $part,
                                                'expandable' => ! empty($row['properties']) || ! empty($row['lines']) || ! empty($row['executed']),
                                                'executed' => ! empty($row['executed']),
                                            ])
                                        </td>
                                        {{-- From ToolQuestionHelper::getHumanReadableAnswer(), which escapes what someone typed in. --}}
                                        <td>{!! $row['summary'] ?? '–' !!}</td>
                                    </tr>
                                    @foreach($row['properties'] as $property)
                                        <tr class="bg-gray bg-opacity-50" x-show="open" style="display: none;">
                                            <td class="italic">{{ $property['label'] }}</td>
                                            <td class="italic">{!! $property['answer'] !!}</td>
                                        </tr>
                                    @endforeach
                                    @foreach($row['lines'] as $line)
                                        <tr class="bg-gray bg-opacity-50" x-show="open" style="display: none;">
                                            <td></td>
                                            <td class="italic">{{ $line }}</td>
                                        </tr>
                                    @endforeach
                                    @include('cooperation.frontend.tool.simple-scan.my-plan.parts.house-data-executed', ['executed' => $row['executed'], 'colspan' => 1])
                                </tbody>
                            @endforeach
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
