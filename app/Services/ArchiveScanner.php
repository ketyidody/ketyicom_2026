<?php

namespace App\Services;

use App\Models\ArchiveImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Laravel\Facades\Image;
use InvalidArgumentException;
use Throwable;

class ArchiveScanner
{
    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    /**
     * Import every image in the archive folder that isn't in the DB yet.
     *
     * @param  (callable(string $path, string $status): void)|null  $progress
     * @return array{added: int, skipped: int, invalid: list<string>, failed: array<string, string>}
     */
    public function scan(?callable $progress = null): array
    {
        $disk = $this->disk();
        $root = $this->root();
        $existing = ArchiveImage::pluck('path')->flip();

        $result = ['added' => 0, 'skipped' => 0, 'invalid' => [], 'failed' => []];

        if ($root !== '' && ! $disk->exists($root)) {
            return $result;
        }

        $cachePrefix = $this->cachePath().'/';

        foreach ($disk->allFiles($root) as $path) {
            if (str_starts_with($path, $cachePrefix)) {
                continue;
            }

            if (! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EXTENSIONS, true)) {
                continue;
            }

            if (isset($existing[$path])) {
                $result['skipped']++;

                continue;
            }

            $meta = static::parsePath($this->relativePath($path));

            if ($meta === null) {
                $result['invalid'][] = $path;
                $progress && $progress($path, 'invalid');

                continue;
            }

            try {
                $this->import($disk, $path, $meta);
                $result['added']++;
                $progress && $progress($path, 'added');
            } catch (Throwable $e) {
                $result['failed'][$path] = $e->getMessage();
                Log::error("Archive import failed for {$path}", ['exception' => $e]);
                $progress && $progress($path, 'failed');
            }
        }

        return $result;
    }

    /**
     * Parse "<year>/<month>/<camera>/<film>/<file>" into metadata, or null if it doesn't match.
     */
    public static function parsePath(string $relativePath): ?array
    {
        $parts = explode('/', trim($relativePath, '/'));

        if (count($parts) !== 5) {
            return null;
        }

        [$year, $month, $camera, $film, $filename] = $parts;

        if (! preg_match('/^\d{4}$/', $year) || ! preg_match('/^\d{1,2}$/', $month)) {
            return null;
        }

        if ((int) $month < 1 || (int) $month > 12) {
            return null;
        }

        return [
            'year' => (int) $year,
            'month' => (int) $month,
            'camera' => static::humanize($camera),
            'film' => static::humanize($film),
            'filename' => $filename,
        ];
    }

    /**
     * Import a single file that is already stored in the archive folder.
     */
    public function importPath(string $path): ArchiveImage
    {
        $meta = static::parsePath($this->relativePath($path));

        if ($meta === null) {
            throw new InvalidArgumentException("{$path} doesn't match <year>/<month>/<camera>/<film>/<file>.");
        }

        return $this->import($this->disk(), $path, $meta);
    }

    /**
     * Delete the original, its cached previews and the DB row, then prune folders left empty.
     */
    public function delete(ArchiveImage $image): void
    {
        $disk = $this->disk();
        $paths = array_filter([$image->path, $image->thumbnail_path, $image->medium_path]);

        $disk->delete($paths);
        $image->delete();

        foreach ($paths as $path) {
            $this->pruneEmptyFolders($disk, dirname($path));
        }
    }

    /**
     * Remove $directory and its parents while empty, stopping at the archive and cache roots.
     */
    protected function pruneEmptyFolders(Filesystem $disk, string $directory): void
    {
        $stopAt = array_filter([
            $this->root(),
            $this->cachePath(),
            $this->cachePath().'/medium',
            $this->cachePath().'/thumbnails',
        ], fn ($path) => $path !== '');

        while ($directory !== '.' && $directory !== '' && ! in_array($directory, $stopAt, true)) {
            if ($disk->directories($directory)) {
                return;
            }

            $files = $disk->files($directory);
            // Finder/Explorer metadata shouldn't keep an otherwise empty folder alive.
            if (array_diff(array_map('basename', $files), ['.DS_Store', 'Thumbs.db', 'desktop.ini'])) {
                return;
            }

            $disk->deleteDirectory($directory);
            $directory = dirname($directory);
        }
    }

    /**
     * Folder path for an upload, e.g. "archive/2026/08/Nikon_FM2/Kodak_Gold_200".
     */
    public function folderFor(int $year, int $month, string $camera, string $film): string
    {
        $segments = [
            $year,
            str_pad((string) $month, 2, '0', STR_PAD_LEFT),
            static::folderName($camera),
            static::folderName($film),
        ];

        return ltrim($this->root().'/'.implode('/', $segments), '/');
    }

    /**
     * "Kodak Gold 200" -> "Kodak_Gold_200"
     */
    public static function folderName(string $name): string
    {
        return str_replace(' ', '_', static::humanize($name));
    }

    /**
     * "Kodak_Gold_200" -> "Kodak Gold 200"
     */
    public static function humanize(string $segment): string
    {
        return trim(preg_replace('/\s+/', ' ', str_replace('_', ' ', $segment)));
    }

    public function disk(): Filesystem
    {
        return Storage::disk(config('archive.disk'));
    }

    protected function root(): string
    {
        return trim((string) config('archive.path'), '/');
    }

    protected function cachePath(): string
    {
        return trim((string) config('archive.cache_path'), '/');
    }

    protected function relativePath(string $path): string
    {
        $root = $this->root();

        return $root === '' ? $path : substr($path, strlen($root) + 1);
    }

    protected function import(Filesystem $disk, string $path, array $meta): ArchiveImage
    {
        $image = Image::read($disk->get($path));
        $width = $image->width();
        $height = $image->height();

        $cache = $this->cachePath();
        // Keep the original extension so a.png and a.jpg don't share a preview.
        $relative = $this->relativePath($path).'.jpg';
        $mediumPath = "{$cache}/medium/{$relative}";
        $thumbnailPath = "{$cache}/thumbnails/{$relative}";

        $disk->put($mediumPath, (string) $image->scaleDown(1600, 1600)->toJpeg(85));
        $disk->put($thumbnailPath, (string) $image->scaleDown(480, 480)->toJpeg(80));

        return ArchiveImage::create([
            ...$meta,
            'path' => $path,
            'thumbnail_path' => $thumbnailPath,
            'medium_path' => $mediumPath,
            'width' => $width,
            'height' => $height,
            'file_size' => $disk->size($path),
        ]);
    }
}
