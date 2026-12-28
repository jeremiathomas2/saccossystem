<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $pageTitle ?? 'Dashboard' }} · {{ institution('short_name') }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Google+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
@vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/charts.js'])
</head>
<body>
@include(auth('members')->check() && ! auth('web')->check() ? 'partials.sidebar-member' : 'partials.sidebar')
<main>
    @include('partials.header')
    <div id="v">
        @yield('content')
    </div>
</main>
<div id="pg" aria-hidden="true"></div>
<div class="ov" id="ov" aria-hidden="true"></div>
<aside class="dr" id="dr" role="dialog" aria-modal="true" tabindex="-1" aria-label="Record details"></aside>
<x-toast />
@include('partials.flash')
@stack('scripts')
</body>
</html>
