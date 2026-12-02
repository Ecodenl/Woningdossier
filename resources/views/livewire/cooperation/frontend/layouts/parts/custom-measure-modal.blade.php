@component('cooperation.frontend.layouts.components.modal', [
    'header' => __('cooperation/frontend/tool.form.subject'),
    'id' => $id ?? '',
])
    <div class="flex flex-wrap mb-5">
        @component('cooperation.frontend.layouts.components.form-group', [
           'inputName' => "customMeasureApplicationsFormData.{$index}.name",
           'class' => 'w-full -mt-8 mb-4',
           'id' => "custom-measure-application-{$index}-name-wrapper",
           'withInputSource' => false,
        ])
            <input class="form-input"
                   wire:model.live="customMeasureApplicationsFormData.{{$index}}.name"
                   id="custom-measure-application-{{$index}}-name"
                   placeholder="{{ __('cooperation/frontend/shared.modals.add-measure.subject-placeholder') }}"
                   @if($disabled) disabled @endif
            >
        @endcomponent
        <div class="w-full flex items-center">
            <i class="icon-sm icon-info mr-3"></i>
            <h6 class="heading-6">
                {{ __('cooperation/frontend/shared.modals.add-measure.info') }}
            </h6>
        </div>
        @component('cooperation.frontend.layouts.components.form-group', [
           'inputName' => "customMeasureApplicationsFormData.{$index}.info",
           'class' => 'w-full -mt-4 mb-4',
           'id' => "custom-measure-application-{$index}-info-wrapper",
           'withInputSource' => false,
        ])
            <textarea class="form-input"
                      wire:model.live="customMeasureApplicationsFormData.{{$index}}.info"
                      id="custom-measure-application-{{$index}}-info"
                      placeholder="{{ __('cooperation/frontend/shared.modals.add-measure.info-placeholder') }}"
                      @if($disabled) disabled @endif
            ></textarea>
        @endcomponent
        <div class="w-full flex flex-wrap items-center">
            <i class="icon-sm icon-info mr-3"></i>
            <h6 class="heading-6">
                {{ __('cooperation/frontend/shared.modals.add-measure.measure-category') }}
            </h6>
        </div>
        @component('cooperation.frontend.layouts.components.form-group', [
           'inputName' => "customMeasureApplicationsFormData.{$index}.measure_category",
           'class' => 'w-full -mt-4 mb-4',
           'id' => "custom-measure-application-{$index}-measure-category-wrapper",
           'withInputSource' => false,
        ])
            @component('cooperation.frontend.layouts.components.alpine-select', ['withSearch' => true])
                <select class="form-input hidden"
                        wire:model.live="customMeasureApplicationsFormData.{{$index}}.measure_category"
                        id="custom-measure-application-{{$index}}-measure-category"
                        @if($disabled) disabled @endif
                >
                    <option disabled selected value="">
                        {{ __('default.form.dropdown.choose') }}
                    </option>
                    <option value="" class="text-red">
                        {{ __('default.form.dropdown.none') }}
                    </option>
                    @foreach($measures as $measure)
                        <option value="{{ $measure->id }}">
                            {{ $measure->name }}
                        </option>
                    @endforeach
                </select>
            @endcomponent
        @endcomponent
        <div class="w-full flex items-center">
            <i class="icon-sm icon-info mr-3"></i>
            <h6 class="heading-6">
                {{ __('cooperation/frontend/shared.modals.add-measure.costs') }}
            </h6>
        </div>
         @component('cooperation.frontend.layouts.components.form-group', [
           'inputName' => "customMeasureApplicationsFormData.{$index}.hide_costs",
           'class' => 'w-full -mt-4',
           'id' => "custom-measure-application-{$index}-hide-costs-wrapper",
           'withInputSource' => false,
        ])
            <div class="checkbox-wrapper @if(! $customMeasureApplicationsFormData[$index]['hide_costs']) mb-0 @endif">
                <input type="checkbox" id="custom-measure-application-{{$index}}-hide-costs"
                       @if($disabled) disabled @endif
                       wire:model.live="customMeasureApplicationsFormData.{{$index}}.hide_costs">
                <label for="custom-measure-application-{{$index}}-hide-costs">
                    <span class="checkmark"></span>
                    <span>{{ __('cooperation/frontend/shared.modals.add-measure.hide-costs') }}</span>
                </label>
            </div>
        @endcomponent
        @component('cooperation.frontend.layouts.components.form-group', [
           'inputName' => "customMeasureApplicationsFormData.{$index}.costs.from",
           'class' => 'w-1/2 pr-1 -mt-4 mb-4' . ($customMeasureApplicationsFormData[$index]['hide_costs'] ? ' hidden' : ''),
           'id' => "custom-measure-application-{$index}-costs-from-wrapper",
           'withInputSource' => false,
        ])
            <input class="form-input"
                   wire:model.live="customMeasureApplicationsFormData.{{$index}}.costs.from"
                   @if($disabled) disabled @endif
                   id="custom-measure-application-{{$index}}-costs-from" placeholder="{{ __('default.from') }}">
        @endcomponent
        @component('cooperation.frontend.layouts.components.form-group', [
            'inputName' => "customMeasureApplicationsFormData.{$index}.costs.to",
            'class' => 'w-1/2 pl-1 -mt-4 mb-4' . ($customMeasureApplicationsFormData[$index]['hide_costs'] ? ' hidden' : ''),
            'id' => "custom-measure-application-{$index}-costs-to-wrapper",
            'withInputSource' => false,
        ])
            <input class="form-input"
                   wire:model.live="customMeasureApplicationsFormData.{{$index}}.costs.to"
                   @if($disabled) disabled @endif
                   id="custom-measure-application-{{$index}}-costs-to" placeholder="{{ __('default.to') }}">
        @endcomponent
        <div class="w-full flex items-center">
            <i class="icon-sm icon-info mr-3"></i>
            <h6 class="heading-6">
                {{ __('cooperation/frontend/shared.modals.add-measure.savings-money') }}
            </h6>
        </div>
        @component('cooperation.frontend.layouts.components.form-group', [
            'inputName' => "customMeasureApplicationsFormData.{$index}.savings_money",
            'class' => 'w-full -mt-4 mb-4',
            'id' => "custom-measure-application-{$index}-savings-money-wrapper",
            'withInputSource' => false,
        ])
            <input class="form-input"
                   wire:model.live="customMeasureApplicationsFormData.{{$index}}.savings_money"
                   id="custom-measure-application-{{$index}}-savings-money"
                   @if($disabled) disabled @endif
                   placeholder="{{ __('cooperation/frontend/shared.modals.add-measure.savings-money') }}">
        @endcomponent
    </div>
    <div class="w-full border border-gray fixed left-0"></div>
    <div class="flex flex-wrap justify-center mt-14">
        <button wire:click="save({{$index}})"
                @if($disabled) disabled @else wire:loading.attr="disabled" @endif
                class="btn btn-purple w-full">
            <i class="icon-xs icon-plus-purple mr-3"></i>
            @if($isNew)
                {{ __('cooperation/frontend/shared.modals.add-measure.save') }}
            @else
                {{ __('cooperation/frontend/shared.modals.add-measure.update') }}
            @endif
        </button>
    </div>
@endcomponent