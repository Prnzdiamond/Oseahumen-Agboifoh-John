<!DOCTYPE html>
<html>
<body style="font: 16px/1.5 system-ui, sans-serif; color: #0f172a; max-width: 34rem;">
    @foreach ($leads as $lead)
        <div style="border-bottom: 1px solid #e2e8f0; padding: 12px 0;">
            <p style="margin: 0;"><strong>{{ $lead->name }}</strong>, {{ $lead->city }} {{ $lead->country }} ({{ $lead->channel }})</p>
            <p style="margin: 4px 0;">{{ $lead->problem }}@unless ($lead->confirmed) <em>(unconfirmed)</em>@endunless</p>
            <p style="margin: 4px 0; color: #475569;">{{ $lead->message }}</p>
            <p style="margin: 8px 0 0;">
                @if ($lead->channel === 'whatsapp')
                    <a href="{{ $lead->chatUrl() }}" style="background: #2563eb; color: #fff; padding: 8px 14px; border-radius: 8px; text-decoration: none;">Send on WhatsApp</a>
                    <a href="{{ $lead->actionUrl() }}" style="margin-left: 12px; color: #2563eb;">Edit, mark sent or skip</a>
                @else
                    <a href="{{ $lead->actionUrl() }}" style="background: #2563eb; color: #fff; padding: 8px 14px; border-radius: 8px; text-decoration: none;">{{ $lead->channel === 'email' ? 'Review and send' : 'Copy and open' }}</a>
                @endif
            </p>
        </div>
    @endforeach
</body>
</html>
