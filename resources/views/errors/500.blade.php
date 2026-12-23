{{-- Laravel has its own page for 500, which comes before "5xx" unless this file exists. --}}
@include('errors.layout', ['error' => '5xx', 'retry' => true])
