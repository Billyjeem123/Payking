@php
    $content = [
        'terms_accepted' => ['Terms accepted', 'You can now return to the app to continue your verification.'],
        'submitted' => ['Verification submitted', 'You can now return to the app. We will update your status once the review is complete.'],
        'complete' => ['Verification complete', 'Your account is already verified. You can return to the app.'],
        'processing' => ['Setting up your verification', 'This is taking a little longer than usual. This page will refresh automatically.'],
        'failed' => ['We could not continue', 'Something went wrong while starting your verification. Return to the app and try again.'],
        'expired' => ['This link has expired', 'Return to the app and start verification again to get a new link.'],
    ][$state] ?? ['Verification', 'You can now return to the app.'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    @if ($state === 'processing')
        <meta http-equiv="refresh" content="10">
    @endif
    <title>{{ $content[0] }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #f5f6f8; color: #1c1f26; }
        main { max-width: 420px; margin: 16px; padding: 32px 24px; background: #fff; border-radius: 12px; text-align: center;
            box-shadow: 0 1px 4px rgba(0, 0, 0, .08); }
        h1 { font-size: 20px; margin: 0 0 12px; }
        p { font-size: 15px; line-height: 1.5; margin: 0 0 12px; color: #4a5160; }
        code { display: block; padding: 10px; background: #f0f2f5; border-radius: 8px; font-size: 13px; word-break: break-all; }
    </style>
</head>
<body data-bridge-state="{{ $state }}">
<main>
    <h1>{{ $content[0] }}</h1>
    <p>{{ $content[1] }}</p>
    @if ($state === 'terms_accepted' && $signedAgreementId)
        <code id="signed-agreement-id">{{ $signedAgreementId }}</code>
    @endif
</main>
</body>
</html>
