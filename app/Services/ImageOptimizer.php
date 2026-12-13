<?php

namespace App\Services;

use App\Models\Post;
use GdImage;
use RuntimeException;
use Throwable;


class ImageOptimizer
{
    public const MAX_WIDTH = 1600;

    public const QUALITY = 80;

    public const SMALL_ENOUGH_BYTES = 300 * 1024;

    public const DIR = '_optimized';

    private const FORMATS = ['jpg', 'jpeg', 'png', 'webp'];

    /** @var array{mtime: int, data: array}|null */
    private static ?array $cache = null;

    public static function available(): bool
    {
        return extension_loaded('gd');
    }

    public static function optimizedFor(string $file): ?string
    {
        $copy = self::manifest()[$file]['file'] ?? null;

        return $copy !== null && is_file(Post::mediaPath($copy)) ? $copy : null;
    }

    public function optimize(string $file): ?string
    {
        $source = Post::mediaPath($file);
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));

        if (! is_file($source) || ! in_array($ext, self::FORMATS, true)) {
            return null;
        }

        $hash = substr((string) md5_file($source), 0, 10);
        $entry = self::manifest()[$file] ?? null;

        if ($entry !== null && $entry['hash'] === $hash
            && ($entry['file'] === null || is_file(Post::mediaPath($entry['file'])))) {
            return null;
        }

        $size = (int) filesize($source);
        $width = (int) (getimagesize($source)[0] ?? 0);

        if ($width <= self::MAX_WIDTH && $size <= self::SMALL_ENOUGH_BYTES) {
            $this->remember($file, $hash, null, $entry);

            return "{$file}: small enough, original used";
        }

        if (! self::available()) {
            return "{$file}: NOT optimized, PHP extension gd is missing";
        }

        if (in_array($ext, ['jpg', 'jpeg'], true) && ! function_exists('exif_read_data')) {
            return "{$file}: NOT optimized, PHP extension exif is missing (photo could end up rotated)";
        }

        try {
            $this->raiseMemoryLimit();

            $image = $this->load($source, $ext);
            $image = $this->applyOrientation($image, $source, $ext);

            if (imagesx($image) > self::MAX_WIDTH) {
                $scaled = imagescale($image, self::MAX_WIDTH, -1, IMG_BICUBIC);
                if ($scaled === false) {
                    throw new RuntimeException('resizing failed');
                }
                $image = $scaled;
            }

            $format = $this->outputFormat($ext);
            $copy = self::DIR.'/'.$file.'.'.$hash.'.'.$format;
            $target = Post::mediaPath($copy);

            $this->ensureDirectory(dirname($target));
            $this->save($image, $target, $format);
        } catch (Throwable $e) {
            return "{$file}: NOT optimized ({$e->getMessage()})";
        }

        clearstatcache(true, $target);
        $newSize = (int) filesize($target);

        if ($newSize >= $size) {
            @unlink($target);
            $this->remember($file, $hash, null, $entry);

            return "{$file}: copy was not smaller, original used";
        }

        $this->remember($file, $hash, $copy, $entry);

        return sprintf('%s → %s (%d KB → %d KB)', $file, $copy, intdiv($size, 1024), intdiv($newSize, 1024));
    }

    private function load(string $path, string $ext): GdImage
    {
        $image = match ($ext) {
            'jpg', 'jpeg' => @imagecreatefromjpeg($path),
            'png' => @imagecreatefrompng($path),
            'webp' => @imagecreatefromwebp($path),
        };

        if (! $image instanceof GdImage) {
            throw new RuntimeException('cannot read the image');
        }

        return $image;
    }

    private function applyOrientation(GdImage $image, string $path, string $ext): GdImage
    {
        if (! in_array($ext, ['jpg', 'jpeg'], true)) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $orientation = (int) ($exif['Orientation'] ?? 1);

        switch ($orientation) {
            case 2:
                imageflip($image, IMG_FLIP_HORIZONTAL);
                break;
            case 3:
                $image = imagerotate($image, 180, 0);
                break;
            case 4:
                imageflip($image, IMG_FLIP_VERTICAL);
                break;
            case 5:
                $image = imagerotate($image, -90, 0);
                imageflip($image, IMG_FLIP_HORIZONTAL);
                break;
            case 6:
                $image = imagerotate($image, -90, 0);
                break;
            case 7:
                $image = imagerotate($image, 90, 0);
                imageflip($image, IMG_FLIP_HORIZONTAL);
                break;
            case 8:
                $image = imagerotate($image, 90, 0);
                break;
        }

        if (! $image instanceof GdImage) {
            throw new RuntimeException('rotating failed');
        }

        return $image;
    }

    private function outputFormat(string $ext): string
    {
        if (function_exists('imagewebp') && (imagetypes() & IMG_WEBP)) {
            return 'webp';
        }

        return $ext === 'png' ? 'png' : 'jpg';
    }

    private function save(GdImage $image, string $path, string $format): void
    {
        if ($format !== 'jpg') {
            imagealphablending($image, false);
            imagesavealpha($image, true);
        } else {
            imageinterlace($image, true);
        }

        $ok = match ($format) {
            'webp' => imagewebp($image, $path, self::QUALITY),
            'png' => imagepng($image, $path, 9),
            default => imagejpeg($image, $path, self::QUALITY),
        };

        if (! $ok) {
            throw new RuntimeException("cannot write {$path}");
        }
    }

    private function raiseMemoryLimit(): void
    {
        $current = (string) ini_get('memory_limit');
        if ($current === '-1') {
            return;
        }

        $bytes = (int) $current * match (strtolower(substr($current, -1))) {
                'g' => 1024 ** 3,
                'm' => 1024 ** 2,
                'k' => 1024,
                default => 1,
            };

        if ($bytes < 512 * 1024 ** 2) {
            @ini_set('memory_limit', '512M');
        }
    }

    private function ensureDirectory(string $dir): void
    {
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException("cannot create {$dir}");
        }
    }

    private function remember(string $file, string $hash, ?string $copy, ?array $previous): void
    {
        if ($previous !== null && $previous['file'] !== null && $previous['file'] !== $copy) {
            @unlink(Post::mediaPath($previous['file']));
        }

        $data = self::manifest();
        $data[$file] = ['hash' => $hash, 'file' => $copy];
        ksort($data);

        $path = self::manifestPath();
        $this->ensureDirectory(dirname($path));
        file_put_contents(
            $path,
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            LOCK_EX,
        );

        self::$cache = null;
    }

    private static function manifest(): array
    {
        $path = self::manifestPath();
        clearstatcache(true, $path);
        $mtime = is_file($path) ? (int) filemtime($path) : 0;

        if (self::$cache === null || self::$cache['mtime'] !== $mtime) {
            $data = $mtime > 0 ? json_decode((string) file_get_contents($path), true) : [];
            self::$cache = ['mtime' => $mtime, 'data' => is_array($data) ? $data : []];
        }

        return self::$cache['data'];
    }

    private static function manifestPath(): string
    {
        return Post::mediaPath(self::DIR.'/manifest.json');
    }
}
