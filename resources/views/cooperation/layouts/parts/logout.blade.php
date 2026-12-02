<form id="logout-form" action="{{ route('cooperation.auth.logout', compact('cooperation')) }}" method="POST">
    @csrf

    <button class="as-link in-text">
        {{ __('auth.logout.form.header') }}
    </button>
</form>