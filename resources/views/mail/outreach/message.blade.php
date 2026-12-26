{{-- Plain text, so nothing is HTML-escaped. --}}
{!! $lead->message !!}

--
Not interested? Unsubscribe: {!! $lead->unsubscribeUrl() !!}
@if ($settings->postal_address)
{!! $settings->postal_address !!}
@endif
