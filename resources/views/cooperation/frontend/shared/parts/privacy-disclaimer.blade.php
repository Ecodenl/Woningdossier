<div class="mt-5 flex flex-row flex-wrap justify-center w-full">
    <div class="w-5/12 flex flex-row flex-wrap justify-end">
        <a href="{{ route('cooperation.privacy.index') }}" class="text-white">
            {{ __('default.privacy-policy') }}
        </a>
    </div>
    <div class="flex flex-row flex-wrap justify-center" style="width: 1rem;">
        <span class="text-white">|</span>
    </div>
    <div class="w-5/12 flex flex-row flex-wrap justify-start">
        <a href="{{ route('cooperation.disclaimer.index') }}" class="text-white">
            {{ __('default.disclaimer') }}
        </a>
    </div>
</div>