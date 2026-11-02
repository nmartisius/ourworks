    <title>{{ $work->title }} — {{ config('app.name') }}</title>
    <meta name="description" content="{{ $description }}">
    <link rel="canonical" href="{{ $url }}">
    <meta property="og:type" content="article">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:title" content="{{ $work->title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $url }}">
@if ($coverUrl)
    <meta property="og:image" content="{{ $coverUrl }}">
@endif
    <meta name="twitter:card" content="{{ $coverUrl ? 'summary_large_image' : 'summary' }}">
