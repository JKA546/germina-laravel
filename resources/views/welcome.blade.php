<!DOCTYPE html>
<html lang="en">
<head>
    {{--
        Laravel Welcome View (resources/views/welcome.blade.php)
        -----------------------------------------------------------------------
        HOW LARAVEL SERVES THE PWA:
        Laravel serves static files directly from the `public/` directory.
        When a visitor opens `http://localhost:8000/`, this Blade view redirects
        immediately to `/index.html` (the PWA entry point) and provides a fallback
        "Launch Germina App" button if JavaScript redirects are disabled.
    --}}
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="refresh" content="0; url=/index.html">
    <title>Germina — Your Farm in Your Phone</title>
    <link rel="stylesheet" href="/css/style.css">
    <script>
        window.location.replace('/index.html');
    </script>
</head>
<body>
    <main class="container" style="text-align: center; padding-top: 64px;">
        <div class="card">
            <h1 style="color: #2e7d32; margin-bottom: 8px;">🌱 GERMINA</h1>
            <p class="muted-text" style="margin-bottom: 18px;">
                Highland Greenhouse Microclimate &amp; Growing Media Tracker
            </p>
            <a href="/index.html" class="btn btn-primary btn-full">Launch Germina App</a>
        </div>
    </main>
</body>
</html>