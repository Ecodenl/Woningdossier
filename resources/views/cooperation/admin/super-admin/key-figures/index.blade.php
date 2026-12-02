@extends('cooperation.admin.layouts.app', [
    'panelTitle' => __('woningdossier.cooperation.admin.super-admin.key-figures.index.header')
])

@section('content')
    <div class="w-full data-table">
        <h2 class="heading-2 w-full mt-5 mb-2">
            {{ __('woningdossier.cooperation.admin.super-admin.key-figures.index.sections.general') }}
        </h2>
        <table class="table fancy-table table-auto table-divided">
            <thead>
                <tr>
                    <th>{{ __('woningdossier.cooperation.admin.super-admin.key-figures.index.table.title') }}</th>
                    <th>{{ __('woningdossier.cooperation.admin.super-admin.key-figures.index.table.key-figure') }}</th>
                    <th>{{ __('woningdossier.cooperation.admin.super-admin.key-figures.index.table.key-figure-unit') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($keyfigures as $step => $keyfigureData)
                    @foreach($keyfigureData as $kengetalConstant => $kengetal)
                        @php
                            $translationKey = 'key-figures.' . $step . '.' . $kengetalConstant . '.title';
                            $kengetalTitle = __($translationKey);
                            $unitTranslationKey = 'key-figures.' . $step . '.' . $kengetalConstant . '.unit';
                            $kengetalUnit = __($unitTranslationKey);
                        @endphp
                        <tr>
                            <td>
                                @if($translationKey == $kengetalTitle)
                                    {!! $kengetalConstant !!}
                                @else
                                    {!! $kengetalTitle !!}
                                @endif
                            </td>
                            <td>{{$kengetal}}</td>
                            <td>
                                @if($unitTranslationKey != $kengetalUnit)
                                    {!! __('key-figures.' . $step . '.' . $kengetalConstant .'.unit') !!}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>
        <h2 class="heading-2 w-full mt-5 mb-2">
            {{ __('woningdossier.cooperation.admin.super-admin.key-figures.index.sections.measure_applications') }}
        </h2>
        <table class="table fancy-table table-auto table-divided">
            <thead>
                <tr>
                    <th>{{ __('woningdossier.cooperation.admin.super-admin.key-figures.index.table.measure_applications.measure-name') }}</th>
                    <th>{{ __('woningdossier.cooperation.admin.super-admin.key-figures.index.table.measure_applications.costs') }}</th>
                    <th>{{ __('woningdossier.cooperation.admin.super-admin.key-figures.index.table.measure_applications.cost-unit') }}</th>
                    <th>{{ __('woningdossier.cooperation.admin.super-admin.key-figures.index.table.measure_applications.minimal-costs') }}</th>
                    <th>{{ __('woningdossier.cooperation.admin.super-admin.key-figures.index.table.measure_applications.maintenance-interval') }}</th>
                    <th>{{ __('woningdossier.cooperation.admin.super-admin.key-figures.index.table.measure_applications.maintenance-unit') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach($measureApplications as $measureApplication)
                    <tr>
                        <td>{{$measureApplication->measure_name}}</td>
                        <td>{{$measureApplication->costs}}</td>
                        <td>{{$measureApplication->cost_unit}}</td>
                        <td>{{$measureApplication->minimal_costs}}</td>
                        <td>{{$measureApplication->maintenance_interval}}</td>
                        <td>{{$measureApplication->maintenance_unit}}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection