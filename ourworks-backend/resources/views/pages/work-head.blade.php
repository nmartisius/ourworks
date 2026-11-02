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
@if ($work->published_at)
    <meta property="article:published_time" content="{{ $work->published_at->toAtomString() }}">
@endif
@if ($work->content_updated_at)
    <meta property="article:modified_time" content="{{ $work->content_updated_at->toAtomString() }}">
@endif
@foreach ($work->tags as $tag)
    <meta property="article:tag" content="{{ $tag->name }}">
@endforeach
    <script type="application/ld+json">{!! json_encode($structuredData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !!}</script>
