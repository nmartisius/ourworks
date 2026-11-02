{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach ($pages as $path)
  <url><loc>{{ $site }}{{ $path }}</loc></url>
@endforeach
@foreach ($tags as $tagId)
  <url><loc>{{ $site }}/tags/{{ $tagId }}</loc></url>
@endforeach
@foreach ($works as $work)
  <url>
    <loc>{{ $site }}/works/{{ $work->id }}</loc>
    <lastmod>{{ ($work->content_updated_at ?? $work->published_at)->toAtomString() }}</lastmod>
  </url>
@endforeach
</urlset>
