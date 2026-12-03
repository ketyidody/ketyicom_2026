<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ArchiveImage;
use App\Services\ArchiveScanner;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ArchiveController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->only(ArchiveImage::FILTERS);

        return Inertia::render('Admin/Archive/Index', [
            'images' => ArchiveImage::filter($filters)
                ->orderBy('path')
                ->paginate(60)
                ->withQueryString(),
            'filters' => $filters,
            'options' => ArchiveImage::filterOptions(),
        ]);
    }

    public function image(ArchiveImage $archiveImage, string $size, ArchiveScanner $scanner)
    {
        $path = match ($size) {
            'thumbnail' => $archiveImage->thumbnail_path ?? $archiveImage->path,
            'medium' => $archiveImage->medium_path ?? $archiveImage->path,
            'original' => $archiveImage->path,
        };

        $disk = $scanner->disk();
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, $archiveImage->filename, [
            'Cache-Control' => 'private, max-age=604800',
        ]);
    }
}
