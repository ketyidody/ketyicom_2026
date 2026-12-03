<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ArchivePhotoResource;
use App\Models\ArchiveImage;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class ArchiveController extends Controller
{
    public function years()
    {
        return ['data' => ArchiveImage::toBase()
            ->selectRaw('year, count(*) as photo_count')
            ->groupBy('year')
            ->orderByDesc('year')
            ->get()
            ->map(fn ($row) => ['year' => (int) $row->year, 'photo_count' => (int) $row->photo_count])];
    }

    public function months(int $year)
    {
        return ['data' => ArchiveImage::toBase()
            ->where('year', $year)
            ->selectRaw('month, count(*) as photo_count')
            ->groupBy('month')
            ->orderBy('month')
            ->get()
            ->map(fn ($row) => [
                'year' => $year,
                'month' => (int) $row->month,
                'name' => date('F', mktime(0, 0, 0, (int) $row->month, 1)),
                'photo_count' => (int) $row->photo_count,
            ])];
    }

    public function cameras()
    {
        return $this->countsBy('camera');
    }

    public function films()
    {
        return $this->countsBy('film');
    }

    public function locations()
    {
        return $this->countsBy('location');
    }

    public function photosForYear(Request $request, int $year)
    {
        return $this->paginated($request, ['year' => $year]);
    }

    public function photosForMonth(Request $request, int $year, int $month)
    {
        return $this->paginated($request, ['year' => $year, 'month' => $month]);
    }

    public function photosForCamera(Request $request, string $camera)
    {
        return $this->paginated($request, ['camera' => $camera]);
    }

    public function photosForFilm(Request $request, string $film)
    {
        return $this->paginated($request, ['film' => $film]);
    }

    public function photosForLocation(Request $request, string $location)
    {
        return $this->paginated($request, ['location' => $location]);
    }

    public function photos(Request $request)
    {
        return $this->paginated($request, $request->validate($this->filterRules()));
    }

    /**
     * Camera, film and location options for the given filters. Each list ignores its own
     * filter, so the current choice can still be swapped, and every option has photos.
     */
    public function filters(Request $request)
    {
        $filters = $request->validate($this->filterRules());

        return ['data' => [
            'cameras' => $this->facet('camera', Arr::except($filters, 'camera')),
            'films' => $this->facet('film', Arr::except($filters, 'film')),
            'locations' => $this->facet('location', Arr::except($filters, 'location')),
        ]];
    }

    private function filterRules(): array
    {
        return [
            'year' => 'nullable|integer',
            'month' => 'nullable|integer|between:1,12',
            'camera' => 'nullable|string',
            'film' => 'nullable|string',
            'location' => 'nullable|string',
            'search' => 'nullable|string|max:255',
        ];
    }

    private function countsBy(string $column): array
    {
        return ['data' => $this->facet($column)];
    }

    private function facet(string $column, array $filters = [])
    {
        return ArchiveImage::filter($filters)
            ->toBase()
            ->whereNotNull($column)
            ->selectRaw("{$column} as name, count(*) as photo_count")
            ->groupBy($column)
            ->orderBy($column)
            ->get()
            ->map(fn ($row) => ['name' => $row->name, 'photo_count' => (int) $row->photo_count]);
    }

    private function paginated(Request $request, array $filters)
    {
        $perPage = min(max((int) $request->query('per_page', 50), 1), 100);

        return ArchivePhotoResource::collection(
            ArchiveImage::filter($filters)->orderBy('path')->paginate($perPage)->withQueryString()
        );
    }
}
