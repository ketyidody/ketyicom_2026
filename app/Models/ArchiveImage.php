<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ArchiveImage extends Model
{
    public const FILTERS = ['year', 'month', 'camera', 'film', 'location', 'search'];

    protected $fillable = [
        'path',
        'filename',
        'year',
        'month',
        'camera',
        'film',
        'location',
        'title',
        'description',
        'thumbnail_path',
        'medium_path',
        'width',
        'height',
        'file_size',
    ];

    protected $casts = [
        'year' => 'integer',
        'month' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
        'file_size' => 'integer',
    ];

    protected $appends = ['thumbnail_url', 'medium_url', 'original_url'];

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['year'] ?? null, fn ($q, $v) => $q->where('year', $v))
            ->when($filters['month'] ?? null, fn ($q, $v) => $q->where('month', $v))
            ->when($filters['camera'] ?? null, fn ($q, $v) => $q->where('camera', $v))
            ->when($filters['film'] ?? null, fn ($q, $v) => $q->where('film', $v))
            ->when($filters['location'] ?? null, function ($q, $v) {
                $v === '__none__' ? $q->whereNull('location') : $q->where('location', $v);
            })
            ->when($filters['search'] ?? null, function ($q, $v) {
                // '!' as escape char works the same in MySQL and SQLite.
                $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $v).'%';
                $q->where(function ($q) use ($pattern) {
                    foreach (['filename', 'title', 'description', 'location'] as $column) {
                        $q->orWhereRaw("{$column} like ? escape '!'", [$pattern]);
                    }
                });
            });
    }

    /**
     * Distinct values for the filter dropdowns.
     */
    public static function filterOptions(): array
    {
        return [
            'years' => static::distinctValues('year', desc: true),
            'cameras' => static::distinctValues('camera'),
            'films' => static::distinctValues('film'),
            'locations' => static::distinctValues('location'),
        ];
    }

    public static function distinctValues(string $column, bool $desc = false)
    {
        return static::query()
            ->whereNotNull($column)
            ->distinct()
            ->orderBy($column, $desc ? 'desc' : 'asc')
            ->pluck($column);
    }

    public function getThumbnailUrlAttribute(): string
    {
        return route('admin.archive.image', [$this, 'thumbnail']);
    }

    public function getMediumUrlAttribute(): string
    {
        return route('admin.archive.image', [$this, 'medium']);
    }

    public function getOriginalUrlAttribute(): string
    {
        return route('admin.archive.image', [$this, 'original']);
    }
}
