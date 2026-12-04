<?php

namespace App\Http\Controllers;

use App\Models\ArchiveImage;
use App\Services\ArchiveScanner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ArchiveController extends Controller
{
    /** Category levels, in folder order. */
    private const LEVELS = ['year', 'month', 'camera', 'film'];

    private const FACETS = ['year', 'month', 'camera', 'film'];

    private const PER_PAGE = 48;

    public function show(Request $request, ?string $year = null, ?string $month = null, ?string $camera = null, ?string $film = null)
    {
        $path = array_filter([
            'year' => $year !== null ? (int) $year : null,
            'month' => $month !== null ? (int) $month : null,
            'camera' => $camera !== null ? ArchiveScanner::humanize($camera) : null,
            'film' => $film !== null ? ArchiveScanner::humanize($film) : null,
        ], fn ($v) => $v !== null);

        abort_if(isset($path['month']) && ($path['month'] < 1 || $path['month'] > 12), 404);
        abort_unless($this->scoped($path)->exists(), 404);

        // Filters on dimensions already fixed by the category path are ignored.
        $filters = collect($request->validate([
            'year' => 'nullable|integer',
            'month' => 'nullable|integer|between:1,12',
            'camera' => 'nullable|string|max:255',
            'film' => 'nullable|string|max:255',
            'view' => ['nullable', Rule::in(['photos', 'categories'])],
        ]))->only(self::FACETS)
            ->filter(fn ($v) => $v !== null && $v !== '')
            ->except(array_keys($path))
            ->map(fn ($v, $key) => in_array($key, ['year', 'month']) ? (int) $v : $v)
            ->all();

        $constraints = $path + $filters;
        $nextLevel = collect(self::LEVELS)->first(fn ($level) => ! isset($path[$level]));
        // Filtering shows the matching photos unless the visitor explicitly asked for categories.
        $view = $request->input('view');
        $showPhotos = $nextLevel === null || $view === 'photos' || ($filters !== [] && $view !== 'categories');

        $photos = null;
        if ($showPhotos || $request->wantsJson()) {
            $photos = $this->scoped($constraints)->orderBy('path')->paginate(self::PER_PAGE)->withQueryString();
            $photos->setCollection($photos->getCollection()->map(fn (ArchiveImage $image) => $this->photo($image)));
        }

        if ($request->wantsJson()) {
            return $photos;
        }

        return Inertia::render('Archive/Index', [
            'path' => $path,
            'breadcrumbs' => $this->breadcrumbs($path),
            'filters' => (object) $filters,
            'facets' => $this->facets($path, $filters),
            'categories' => $nextLevel && ! $showPhotos ? $this->categories($nextLevel, $constraints, $path, $filters) : [],
            'nextLevel' => $nextLevel,
            'showPhotos' => $showPhotos,
            'photos' => $photos,
            'total' => $photos?->total() ?? $this->scoped($constraints)->count(),
        ]);
    }

    public function image(ArchiveImage $archiveImage, string $size, ArchiveScanner $scanner)
    {
        $path = match ($size) {
            'thumbnail' => $archiveImage->thumbnail_path ?? $archiveImage->path,
            'medium' => $archiveImage->medium_path ?? $archiveImage->path,
        };

        $disk = $scanner->disk();
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, $archiveImage->filename, [
            'Cache-Control' => 'public, max-age=604800',
        ]);
    }

    private function scoped(array $constraints): Builder
    {
        $query = ArchiveImage::query();
        foreach ($constraints as $column => $value) {
            $query->where($column, $value);
        }

        return $query;
    }

    /**
     * Options for each filter, narrowed by the path and every *other* active filter,
     * so picking any option never leads to an empty result.
     */
    private function facets(array $path, array $filters): array
    {
        $facets = [];
        foreach (self::FACETS as $facet) {
            if (isset($path[$facet])) {
                continue;
            }

            $facets[$facet] = $this->scoped($path + collect($filters)->except($facet)->all())
                ->toBase()
                ->selectRaw("{$facet} as value, count(*) as photo_count")
                ->groupBy($facet)
                ->orderBy($facet, $facet === 'year' ? 'desc' : 'asc')
                ->get()
                ->map(fn ($row) => [
                    'value' => $row->value,
                    'label' => $facet === 'month' ? $this->monthName((int) $row->value) : (string) $row->value,
                    'count' => (int) $row->photo_count,
                ]);
        }

        return $facets;
    }

    private function categories(string $level, array $constraints, array $path, array $filters): array
    {
        $rows = $this->scoped($constraints)
            ->toBase()
            ->selectRaw("{$level} as value, count(*) as photo_count, min(path) as cover_path")
            ->groupBy($level)
            ->orderBy($level, $level === 'year' ? 'desc' : 'asc')
            ->get();

        $covers = ArchiveImage::whereIn('path', $rows->pluck('cover_path'))->get()->keyBy('path');

        // Keep browsing categories (with the same filters) when drilling down.
        $query = $filters !== [] ? $filters + ['view' => 'categories'] : [];

        return $rows->map(function ($row) use ($level, $path, $covers, $query) {
            $cover = $covers->get($row->cover_path);

            return [
                'label' => $level === 'month' ? $this->monthName((int) $row->value) : (string) $row->value,
                'count' => (int) $row->photo_count,
                'url' => $this->categoryUrl($path + [$level => $row->value], $query),
                'cover' => $cover ? route('archive.image', [$cover, 'thumbnail']) : null,
            ];
        })->all();
    }

    private function breadcrumbs(array $path): array
    {
        $crumbs = [['label' => 'Archive', 'url' => route('archive.index')]];
        $partial = [];
        foreach (self::LEVELS as $level) {
            if (! isset($path[$level])) {
                break;
            }
            $partial[$level] = $path[$level];
            $crumbs[] = [
                'label' => $level === 'month' ? $this->monthName($path[$level]) : (string) $path[$level],
                'url' => $this->categoryUrl($partial),
            ];
        }

        return $crumbs;
    }

    private function categoryUrl(array $path, array $query = []): string
    {
        // Filter keys share names with route parameters, so append them as a raw query string.
        $url = route('archive.index', array_values(array_filter([
            $path['year'] ?? null,
            isset($path['month']) ? str_pad((string) $path['month'], 2, '0', STR_PAD_LEFT) : null,
            isset($path['camera']) ? ArchiveScanner::folderName($path['camera']) : null,
            isset($path['film']) ? ArchiveScanner::folderName($path['film']) : null,
        ], fn ($v) => $v !== null)));

        return $query === [] ? $url : $url.'?'.Arr::query($query);
    }

    private function photo(ArchiveImage $image): array
    {
        return [
            'id' => $image->id,
            'title' => $image->title,
            'description' => $image->description,
            'year' => $image->year,
            'month' => $image->month,
            'month_name' => $this->monthName($image->month),
            'camera' => $image->camera,
            'film' => $image->film,
            'location' => $image->location,
            'width' => $image->width,
            'height' => $image->height,
            'thumbnail_url' => route('archive.image', [$image, 'thumbnail']),
            'medium_url' => route('archive.image', [$image, 'medium']),
        ];
    }

    private function monthName(int $month): string
    {
        return date('F', mktime(0, 0, 0, $month, 1));
    }
}
