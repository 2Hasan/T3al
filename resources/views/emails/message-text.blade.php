{!! $heading !!}

@foreach ($lines as $line)
{!! $line !!}

@endforeach
@if ($action)
{!! $action['label'] !!}:
{!! $action['url'] !!}

@endif
@if ($footnote)
{!! $footnote !!}

@endif
T3al · {!! __('app.mail_footer') !!}
