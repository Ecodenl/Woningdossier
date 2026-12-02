@component('cooperation.mail.components.message')
    @component('cooperation.mail.components.text')
        {{ __('cooperation/mail/admin/missing-vbjehuis-municipality-mapping.body.text', ['name' => $municipalityName]) }}
    @endcomponent
@endcomponent