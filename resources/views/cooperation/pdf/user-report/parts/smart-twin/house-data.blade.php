{{--
    The dwelling in the report once the woonplan is SmartTwin's: the same as "Gegevens woning bekijken",
    in place of the summaries of the steps SmartTwin takes over (decision
    2026-10-15-smarttwin-rapport-na-omslagpunt, P5). The blocks one under the other and every part
    opened, as a PDF cannot open anything; no icons, mPDF fails on some (decision
    2026-11-10-smarttwin-huidige-toestand-indeling, H6). See App\Services\SmartTwin\HouseData.
--}}
@php
    /** @var \App\Services\SmartTwin\HouseData $houseData */
    $features = $houseData->features;
    $lang = 'cooperation/frontend/tool.my-plan.house-data';
    $unknown = __('home.dashboard.building.unknown');
@endphp

<h2>@lang('pdf/user-report.pages.simple-scan-answers.current-state')</h2>
@if($houseData->calculatedAt)
    <p>@lang("{$lang}.according-to", ['date' => $houseData->calculatedAt->format('d-m-Y')])</p>
@endif

<div class="group">
    <h3>@lang("{$lang}.characteristics")</h3>
    @include('cooperation.pdf.user-report.parts.answer', [
        'label' => __("{$lang}.address"),
        'answer' => e($houseData->address ?? $unknown),
    ])
    @include('cooperation.pdf.user-report.parts.answer', [
        'label' => __('home.dashboard.building.type'),
        'answer' => e($features?->buildingType?->name ?? $features?->buildingTypeCategory?->name ?? $unknown),
    ])
    @include('cooperation.pdf.user-report.parts.answer', [
        'label' => __('home.dashboard.building.build-year'),
        'answer' => e($features?->build_year ?? $unknown),
    ])
    @include('cooperation.pdf.user-report.parts.answer', [
        'label' => __('home.dashboard.building.surface'),
        'answer' => $features?->surface ? \App\Helpers\NumberFormatter::format($features->surface, 0) . ' m²' : e($unknown),
    ])
    @include('cooperation.pdf.user-report.parts.answer', [
        'label' => __('home.dashboard.building.energy-label.official'),
        'answer' => e($features?->energyLabel?->name ?? $unknown),
    ])
    @include('cooperation.pdf.user-report.parts.smart-twin.house-data-rows', ['rows' => $houseData->general])
    @if(! is_null($houseData->residents))
        @include('cooperation.pdf.user-report.parts.answer', [
            'label' => __("{$lang}.residents"),
            'answer' => e($houseData->residents),
        ])
    @endif
</div>

<div class="group">
    <h3>@lang("{$lang}.energy")</h3>
    @include('cooperation.pdf.user-report.parts.answer', [
        'label' => __('home.dashboard.building.energy-label.estimated'),
        'answer' => e($houseData->estimatedEnergyLabel ?? $unknown),
    ])
    @foreach($houseData->energy as $key => $value)
        @include('cooperation.pdf.user-report.parts.answer', [
            'label' => __("{$lang}.energy-labels.{$key}"),
            'answer' => e($value),
        ])
    @endforeach
</div>

@if(! empty($houseData->building))
    <div class="group">
        <h3>@lang("{$lang}.building")</h3>
        @foreach($houseData->building as $part => $row)
            <h4>@lang("{$lang}.parts.{$part}")</h4>
            @foreach(['execution', 'quality', 'area'] as $column)
                @continue(is_null($row[$column]))
                @include('cooperation.pdf.user-report.parts.answer', [
                    'label' => __("{$lang}.columns.{$column}"),
                    'answer' => e($row[$column]),
                ])
            @endforeach
            @foreach($row['lines'] as $line)
                @include('cooperation.pdf.user-report.parts.answer', [
                    'label' => collect([$line['name'], $line['execution']])->filter()->implode(', ') ?: '–',
                    'answer' => collect([$line['quality'], $line['area']])->filter()->map(fn (string $value) => e($value))->implode(', '),
                    'class' => 'pl-2',
                ])
            @endforeach
            @include('cooperation.pdf.user-report.parts.smart-twin.house-data-executed', ['executed' => $row['executed']])
        @endforeach
    </div>
@endif

@if(! empty($houseData->installations))
    <div class="group">
        <h3>@lang("{$lang}.installations")</h3>
        @foreach($houseData->installations as $part => $row)
            <h4>@lang("{$lang}.parts.{$part}")</h4>
            {{-- The summary and properties come from ToolQuestionHelper::getHumanReadableAnswer(), which escapes what someone typed in. --}}
            @include('cooperation.pdf.user-report.parts.answer', [
                'label' => __("{$lang}.columns.summary"),
                'answer' => $row['summary'] ?? '–',
            ])
            @include('cooperation.pdf.user-report.parts.smart-twin.house-data-rows', ['rows' => $row['properties']])
            @foreach($row['lines'] as $line)
                @include('cooperation.pdf.user-report.parts.answer', [
                    'label' => '',
                    'answer' => e($line),
                ])
            @endforeach
            @include('cooperation.pdf.user-report.parts.smart-twin.house-data-executed', ['executed' => $row['executed']])
        @endforeach
    </div>
@endif
