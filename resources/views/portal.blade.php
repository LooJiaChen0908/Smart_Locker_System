<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Parcel Pickup Portal</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <div id="app"></div>
    <script>
        window.portal = {{ Illuminate\Support\Js::from([
            'page' => $page,
            'base' => rtrim(route('home'), '/'),
            'errors' => $errors->getMessages(),
            'old' => Illuminate\Support\Arr::only(session()->getOldInput(), [
                'email', 'tracking_number', 'recipient_name', 'recipient_email', 'recipient_phone', 'description',
                'code', 'location', 'size', 'notes', 'locker_id',
            ]),
            'data' => $data ?? [],
            'user' => auth()->user()?->only('name', 'role'),
            'status' => session('status'),
        ]) }};
    </script>
</body>
</html>
