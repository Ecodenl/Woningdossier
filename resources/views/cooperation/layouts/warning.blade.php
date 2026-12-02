@session('warning')
    <div class="alert alert-warning alert-dismissible show" role="alert">
        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
            <span aria-hidden="true">&times;</span>
        </button>
    @if(is_array($value))
        <ul>
        @foreach($value as $warningmsg)
                <li>{{ $warningmsg }}</li>
        @endforeach
        </ul>
    @else
            {!!  $value !!}
        @endif

    </div>
@endsession