<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $pageTitle ?? 'Dashboard' }} · {{ config('saccos.institution.short_name') }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Google+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
@vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/charts.js'])
</head>
<body>
@include('partials.sidebar')
<main>
    @include('partials.header')
    <div id="v">
        @yield('content')
    </div>
</main>
<div id="pg" aria-hidden="true"></div>
<div class="ov" id="ov"></div>
<aside class="dr" id="dr" aria-live="polite"></aside>
<x-toast />
@include('partials.flash')
@stack('scripts')
</body>
</html>
