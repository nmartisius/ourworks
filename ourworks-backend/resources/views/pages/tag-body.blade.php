<main>
  <h1>Works tagged {{ $tag->name }}</h1>
  <p class="muted">{{ $tag->category->label() }} · {{ number_format($total) }} {{ Str::plural('work', $total) }}</p>
@include('pages.work-list', ['works' => $works])
@if ($total > $works->count())
  <p><a href="/works?tags={{ $tag->id }}">See all {{ number_format($total) }} works</a></p>
@endif
</main>
