<rss version="2.0"
     xmlns:atom="http://www.w3.org/2005/Atom"
     xmlns:content="http://purl.org/rss/1.0/modules/content/"
     xmlns:dc="http://purl.org/dc/elements/1.1/"
     xmlns:media="http://search.yahoo.com/mrss/">
    <channel>
        <title>{{ $title }}</title>
        <link>{{ $link }}</link>
        <description>{{ $description }}</description>
        <language>nl-BE</language>
        <lastBuildDate>{{ $lastBuildDate->toRssString() }}</lastBuildDate>
        <atom:link href="{{ $selfUrl }}" rel="self" type="application/rss+xml"/>
        @foreach ($posts as $post)
            <item>
                <title>{{ $post->title }}</title>
                <link>{{ $post->frontendUrl() }}</link>
                <guid isPermaLink="true">{{ $post->frontendUrl() }}</guid>
                <pubDate>{{ $post->published_at->toRssString() }}</pubDate>
                <dc:creator>{{ config('blog.author.name') }}</dc:creator>
                <category>{{ $post->category->name }}</category>
                <description>{{ $post->summary ?? \Illuminate\Support\Str::limit(strip_tags($post->content_html), 200) }}</description>
                @if ($post->image)
                    @php($imageType = $post->imageMediaType())
                    <media:content url="{{ $post->imageUrl() }}" medium="image"@if ($imageType) type="{{ $imageType }}"@endif>
                        <media:description type="plain">{{ $post->image_alt }}</media:description>
                    </media:content>
                    <media:thumbnail url="{{ $post->imageUrl() }}"/>
                @endif
                <content:encoded>{{ $post->coverHtml().$post->content_html }}</content:encoded>
            </item>
        @endforeach
    </channel>
</rss>
