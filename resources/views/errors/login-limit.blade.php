<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign-in paused | Parcel Portal</title>
    @vite('resources/css/app.css')
</head>
<body>
    <main class="card public-card" style="margin: 12vh auto; width: min(92%, 32rem); padding: 2rem">
        <p class="muted">Parcel Portal</p>
        <h1>Sign-in paused</h1>
        <p style="margin:1.5rem 0" role="alert">Too many attempts. Please wait {{ $seconds }} seconds before trying again.</p>
        <a class="button primary" href="{{ route('login') }}">Back to sign in</a>
    </main>
</body>
</html>
