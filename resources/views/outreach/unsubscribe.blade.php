<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Unsubscribe</title>
</head>
<body style="font: 16px/1.5 system-ui, sans-serif; max-width: 30rem; margin: 3rem auto; padding: 0 1rem;">
    @if ($done)
        <p>Done. You will not be contacted again.</p>
    @else
        <p>Stop all messages from me?</p>
        <form method="post" action="{{ request()->fullUrl() }}">
            <button style="font: inherit; padding: .6rem 1rem;">Unsubscribe</button>
        </form>
    @endif
</body>
</html>
