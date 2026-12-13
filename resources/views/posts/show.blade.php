<!doctype html>
<html lang="nl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $post->title }}</title>
    <link rel="canonical" href="{{ $post->frontendUrl() }}">
    <link rel="webmention" href="{{ url('/webmention') }}">
    <link rel="alternate" type="application/rss+xml" title="Blog" href="{{ url('/feed.xml') }}">
</head>
<body>
<article class="h-entry">
    <h1 class="p-name">{{ $post->title }}</h1>

    <p>
        <a class="u-url" href="{{ $post->frontendUrl() }}">
            <time class="dt-published" datetime="{{ $post->published_at->toIso8601String() }}">
                {{ $post->published_at->format('d/m/Y') }}
            </time>
        </a>
        by
        <a class="p-author h-card" href="{{ config('blog.frontend_url') }}">{{ config('blog.author.name') }}</a>
        in <span class="p-category">{{ $post->category->name }}</span>
    </p>

    @if ($post->image)
        <img class="u-featured" src="{{ $post->imageUrl() }}" alt="{{ $post->image_alt }}">
    @endif

    @if ($post->summary)
        <p class="p-summary">{{ $post->summary }}</p>
    @endif

    <div class="e-content">
        {!! $post->content_html !!}
    </div>

    @if ($post->place)
        <p class="p-location h-card">
            <span class="p-name">{{ $post->place->name }}</span>
            <data class="p-latitude" value="{{ $post->place->lat }}"></data>
            <data class="p-longitude" value="{{ $post->place->lng }}"></data>
        </p>
    @endif

    <p><a href="{{ $post->frontendUrl() }}">Read this post on the blog →</a></p>
</article>
</body>
</html>
