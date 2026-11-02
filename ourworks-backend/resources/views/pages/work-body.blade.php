<main>
  <article>
    <h1>{{ $work->title }}</h1>
    <p class="byline">by {{ $work->pseudonym->name }}</p>
@if ($work->summary_html)
    <section class="prose">{!! $work->summary_html !!}</section>
@endif
    <dl class="tag-groups">
@foreach ($tagGroups as $label => $tags)
      <dt>{{ $label }}</dt>
      <dd>
@foreach ($tags as $tag)
        <a href="/tags/{{ $tag->id }}">{{ $tag->name }}</a>@if (! $loop->last), @endif

@endforeach
      </dd>
@endforeach
    </dl>
    <p class="stats">{{ $work->chapter_count }} {{ Str::plural('chapter', $work->chapter_count) }} · {{ number_format($work->word_count) }} words</p>
  </article>
</main>
