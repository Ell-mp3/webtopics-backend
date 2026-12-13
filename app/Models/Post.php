<?php

namespace App\Models;

use App\Observers\PostObserver;
use App\Services\ImageOptimizer;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[ObservedBy(PostObserver::class)]
class Post extends Model
{
    use HasFactory;

    public const MEDIA_DIR = 'media/posts';

    private const MEDIA_TYPES = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        'avif' => 'image/avif',
        'svg' => 'image/svg+xml',
    ];

    protected $fillable = [
        'slug',
        'title',
        'summary',
        'content_md',
        'category_id',
        'place_id',
        'image',
        'image_alt',
        'status',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    public function webmentions(): HasMany
    {
        return $this->hasMany(Webmention::class);
    }

    public function sentWebmentions(): HasMany
    {
        return $this->hasMany(SentWebmention::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function frontendUrl(): string
    {
        return config('blog.frontend_url')."/posts/{$this->slug}";
    }

    public function machineUrl(): string
    {
        return url("/posts/{$this->slug}");
    }

    public static function renderContent(string $markdown): string
    {
        $html = Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);

        return preg_replace_callback('/<img\b[^>]*>/i', function (array $m) {
            $tag = preg_replace_callback('/\bsrc="([^"]*)"/i', function (array $src) {
                $value = html_entity_decode($src[1], ENT_QUOTES | ENT_HTML5);

                return self::isLocalMedia($value)
                    ? 'src="'.e(self::mediaUrl(rawurldecode($value))).'"'
                    : $src[0];
            }, $m[0], 1);

            return str_contains($tag, 'loading=') ? $tag : preg_replace('/^<img\b/i', '<img loading="lazy"', $tag);
        }, $html);
    }


    public static function isLocalMedia(string $file): bool
    {
        return $file !== '' && ! preg_match('~^([a-z][a-z0-9+.\-]*:|/|#)~i', $file);
    }

    public static function mediaBaseUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/'.self::MEDIA_DIR;
    }

    public static function mediaUrl(string $file): string
    {
        if (! self::isLocalMedia($file)) {
            return $file;
        }

        $file = ImageOptimizer::optimizedFor($file) ?? $file;
        $encoded = implode('/', array_map('rawurlencode', explode('/', $file)));

        return self::mediaBaseUrl().'/'.$encoded;
    }

    public static function mediaPath(string $file): string
    {
        return public_path(self::MEDIA_DIR.'/'.$file);
    }

    public static function mediaTypeFor(string $urlOrFile): ?string
    {
        $path = parse_url($urlOrFile, PHP_URL_PATH) ?: $urlOrFile;

        return self::MEDIA_TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;
    }

    public function imageUrl(): ?string
    {
        return $this->image ? self::mediaUrl($this->image) : null;
    }

    public function imageMediaType(): ?string
    {
        $url = $this->imageUrl();

        return $url ? self::mediaTypeFor($url) : null;
    }

    public function coverHtml(): string
    {
        if (! $this->image) {
            return '';
        }

        return '<p><img src="'.e($this->imageUrl()).'" alt="'.e($this->image_alt ?? '').'"></p>';
    }
}
