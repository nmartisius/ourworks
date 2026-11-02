<main>
  <h1>Fan fiction on {{ config('app.name') }}</h1>
  <p>{{ $description }}</p>
@if ($fandoms->isNotEmpty())
  <h2>Fandoms</h2>
  <p class="tag-line">
@foreach ($fandoms as $fandom)
    <a href="/tags/{{ $fandom->id }}">{{ $fandom->name }}</a>@if (! $loop->last), @endif

@endforeach
  </p>
@endif
  <h2>Latest works</h2>
@include('pages.work-list', ['works' => $works])
</main>
