@foreach ($works as $work)
  <article>
    <h2><a href="/works/{{ $work->id }}">{{ $work->title }}</a></h2>
    <p class="byline">by {{ $work->pseudonym->name }}</p>
@if ($work->summary_html)
    <div class="prose">{!! $work->summary_html !!}</div>
@endif
    <p class="tag-line">
@foreach ($work->tags->sortBy(fn ($tag) => $tag->category->sortOrder().':'.$tag->name_normalized) as $workTag)
      <a href="/tags/{{ $workTag->id }}">{{ $workTag->name }}</a>@if (! $loop->last), @endif

@endforeach
    </p>
    <p class="stats">{{ $work->chapter_count }} {{ Str::plural('chapter', $work->chapter_count) }} · {{ number_format($work->word_count) }} words</p>
  </article>
@endforeach
