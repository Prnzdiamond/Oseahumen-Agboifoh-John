<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="referrer" content="no-referrer">
    <title>{{ $lead->name }}</title>
    <style>
        body { font: 16px/1.5 system-ui, sans-serif; margin: 0 auto; max-width: 34rem; padding: 1rem; color: #0f172a; }
        textarea, input[type=text] { width: 100%; box-sizing: border-box; font: inherit; padding: .5rem; border: 1px solid #cbd5e1; border-radius: 8px; }
        button, .button { display: inline-block; font: inherit; padding: .6rem 1rem; margin: .25rem .25rem 0 0; border: 1px solid #2563eb; border-radius: 8px; background: #2563eb; color: #fff; text-decoration: none; cursor: pointer; }
        .quiet { background: #fff; color: #2563eb; }
        .muted { color: #475569; }
    </style>
</head>
<body>
    <h1>{{ $lead->name }}</h1>
    <p class="muted">{{ $lead->city }} {{ $lead->country }} · {{ $lead->channel }} · status: {{ str_replace('_', ' ', $lead->status) }}</p>
    <p>{{ $lead->problem }}@unless ($lead->confirmed) <strong>(unconfirmed)</strong>@endunless</p>
    <p><a href="{{ $lead->evidence_url }}" target="_blank" rel="noopener noreferrer">See the evidence</a></p>

    <form method="post" action="{{ request()->fullUrl() }}">
        @csrf
        @if ($lead->channel === 'email')
            <p class="muted">To {{ $lead->email }}</p>
            <input type="text" name="subject" value="{{ $lead->subject }}">
        @endif
        <textarea id="message" name="message" rows="10">{{ $lead->message }}</textarea>

        @if ($lead->isOpen())
            @if ($lead->channel === 'email')
                <button name="action" value="approve">Approve and send</button>
            @else
                <button type="button" id="copy">Copy</button>
                <a class="button" id="open" href="{{ $lead->chatUrl() }}" target="_blank" rel="noopener noreferrer">Open {{ $lead->channel }}</a>
                <button name="action" value="sent" class="quiet">Sent</button>
            @endif
            <button name="action" value="save" class="quiet">Save edit</button>
            <button name="action" value="skip" class="quiet">Skip</button>
        @endif
    </form>

    <script>
        const box = document.getElementById('message');
        document.getElementById('copy')?.addEventListener('click', async (e) => {
            await navigator.clipboard.writeText(box.value);
            e.target.textContent = 'Copied';
        });
        // WhatsApp carries the text in the link, so follow any edit made here.
        @if ($lead->channel === 'whatsapp')
            box.addEventListener('input', () => {
                const link = document.getElementById('open');
                if (link) link.href = link.href.split('?')[0] + '?text=' + encodeURIComponent(box.value);
            });
        @endif
    </script>
</body>
</html>
