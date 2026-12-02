@php
    // When the temporary upload from Livewire fails, an error is thrown for the upload input. When the input is
    // multiple, one gets thrown for EVERY uploaded file. The error bag is shared with the view but not with
    // the component for whatever reason. We need this to be able to set the correct error message.
    if ($errors->any()) {
        $errorBag = $errors->getBag('default')->getMessages();
        foreach($errorBag as $key => $error) {
            if(Str::startsWith($key, 'document')) {
                $maxSize = MediaHelper::getMaxFileSize($tag);
                $errorToReport = __('validation.custom.uploader.wrong-files') . ' ' . __('validation.custom.uploader.max-size', ['size' => number_format($maxSize / 1000, 0)]);

                if (is_array($error)) {
                    $error = Arr::first($error);
                }

                // So we know the temporary upload char limit is 150; if the error is equal to the translation,
                // we should add this error to inform the user.
                if ($error === __('validation.custom-rules.max-filename-length', ['length' => 150])) {
                    $errorToReport .= ' ' . __('validation.custom-rules.max-filename-length', [
                        'attribute' => __('validation.attributes')['documents.*'],
                        'length' => 150,
                    ]);
                }

                // Because the error key already exists, we can't "add" an error. It would never show. Instead
                // we override the message bag with a new bag that has all the old errors with the document key
                // overridden. It seems the MessageBag has no native way of setting a new message, it's all done in
                // the constructor. We use the __set magic method on the ViewErrorBag to update the default bag.
                $errors->default = new \Illuminate\Support\MessageBag(
                    array_merge($errorBag, ['document' => $errorToReport])
                );
                break;
            }
        }
    }
@endphp

<div class="flex flex-wrap w-full pb-5">
    @component('cooperation.frontend.layouts.components.form-group', [
       'label' => __('cooperation/admin/buildings.show.building-image'),
       'class' => 'w-1/3',
       'withInputSource' => false,
       'id' => 'file-uploader',
       'inputName' => 'document'
    ])
        @if($image instanceof \App\Models\Media)
            @can('view', [$image, $currentInputSource])
                <div class="flex flex-col flex-wrap justify-center items-start w-full gap-4"
                     id="uploaded-image">
                    @if(in_array($image->extension, MediaHelper::getImageMimes(true)))
                        {{-- Image --}}
                        <a href="{{ route('cooperation.media.serve', ['cooperation' => $cooperation, 'media' => $image]) }}"
                           target="_blank" class="inline-flex"
                           title="{{ __('cooperation/frontend/tool.my-plan.uploader.form.header-view') }}">
                            <img src="{{ route('cooperation.media.serve', ['cooperation' => $cooperation, 'media' => $image]) }}" class="object-cover w-full rounded-lg max-w-[25rem]">
                        </a>
                    @else
                        {{-- Document --}}
                        <i class="icon-xxxl icon-other"></i>
                    @endif

                    @can('delete', [$image, $currentInputSource])
                        <button x-on:click="if (confirm('{{ __('cooperation/frontend/tool.my-plan.uploader.form.delete.confirm') }}')) {$wire.call('deleteOldImage'); close(); document.getElementById('uploaded-image').fadeOut(250);}"
                                class="flex px-4 btn btn-outline-red items-center">
                            {{ __('cooperation/frontend/tool.my-plan.uploader.form.delete.title') }}
                            <i class="ml-2 icon-md icon-trash-can-red"></i>
                        </button>
                    @endcan
                </div>

                <hr class="w-full">
            @endcan
        @else
            @can('create', [\App\Models\Media::class, $currentInputSource, $building, $tag])
                <input wire:model.live="document" wire:loading.attr="disabled"
                       class="form-input" id="uploader" type="file" autocomplete="off"
                       {{-- This is a Livewire event we can capture --}}
                       x-on:livewire-upload-finish="$wire.dispatchSelf('uploadDone')">
            @endcan
        @endif
    @endcomponent
</div>
