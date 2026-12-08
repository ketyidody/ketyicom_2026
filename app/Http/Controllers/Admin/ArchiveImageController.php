<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ArchiveImage;
use App\Services\ArchiveScanner;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ArchiveImageController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->only(ArchiveImage::FILTERS);

        return Inertia::render('Admin/Archive/Manage', [
            'images' => ArchiveImage::filter($filters)
                ->orderBy('path')
                ->paginate(48)
                ->withQueryString(),
            'filters' => $filters,
            'options' => ArchiveImage::filterOptions(),
        ]);
    }

    public function edit(Request $request, ArchiveImage $archiveImage)
    {
        $filters = $request->only(ArchiveImage::FILTERS);

        return Inertia::render('Admin/Archive/Edit', [
            'image' => $archiveImage,
            'filters' => $filters,
            'previousId' => ArchiveImage::filter($filters)->where('path', '<', $archiveImage->path)->orderByDesc('path')->value('id'),
            'nextId' => ArchiveImage::filter($filters)->where('path', '>', $archiveImage->path)->orderBy('path')->value('id'),
            'locations' => ArchiveImage::distinctValues('location'),
        ]);
    }

    public function update(Request $request, ArchiveImage $archiveImage)
    {
        $archiveImage->update($request->validate([
            'title' => 'nullable|string|max:255',
            'location' => 'nullable|string|max:255',
            'description' => 'nullable|string',
        ]));

        return back()->with('success', 'Image updated.');
    }

    public function bulkUpdate(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:archive_images,id',
            'location' => 'nullable|string|max:255',
        ]);

        $count = ArchiveImage::whereIn('id', $validated['ids'])
            ->update(['location' => $validated['location'] ?: null]);

        return back()->with('success', "Location updated for {$count} image(s).");
    }

    public function bulkDestroy(Request $request, ArchiveScanner $scanner)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:archive_images,id',
        ]);

        $images = ArchiveImage::whereIn('id', $validated['ids'])->get();
        $images->each(fn (ArchiveImage $image) => $scanner->delete($image));

        return back()->with('success', "Deleted {$images->count()} image(s).");
    }

    public function create()
    {
        return Inertia::render('Admin/Archive/Upload', [
            'cameras' => ArchiveImage::distinctValues('camera'),
            'films' => ArchiveImage::distinctValues('film'),
            'locations' => ArchiveImage::distinctValues('location'),
            'maxFileSizeMb' => 60,
        ]);
    }

    /**
     * Stores one uploaded file into the archive folder and imports it.
     * The upload page sends files one per request to stay under PHP's post/file-count limits.
     */
    public function upload(Request $request, ArchiveScanner $scanner)
    {
        $name = 'required|string|max:100|regex:/^[\pL\pN][\pL\pN _.+()\-]*$/u';

        $validated = $request->validate([
            'year' => 'required|integer|between:1900,2100',
            'month' => 'required|integer|between:1,12',
            'camera' => $name,
            'film' => $name,
            'location' => 'nullable|string|max:255',
            'image' => 'required|file|mimes:jpg,jpeg,png,webp|max:61440',
        ], [
            'camera.regex' => 'Use only letters, numbers, spaces and - . + ( ).',
            'film.regex' => 'Use only letters, numbers, spaces and - . + ( ).',
        ]);

        $folder = $scanner->folderFor(
            $validated['year'],
            $validated['month'],
            $this->existingSpelling('camera', $validated['camera']),
            $this->existingSpelling('film', $validated['film']),
        );

        $file = $request->file('image');
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, ArchiveScanner::EXTENSIONS, true)) {
            $extension = $file->guessExtension();
        }
        $basename = preg_replace('/[^\pL\pN._ -]+/u', '_', pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));
        $path = "{$folder}/{$basename}.{$extension}";

        $disk = $scanner->disk();
        if ($disk->exists($path)) {
            return response()->json(['status' => 'exists', 'message' => 'Already in the archive, skipped.'], 409);
        }

        $disk->putFileAs($folder, $file, "{$basename}.{$extension}");

        try {
            $image = $scanner->importPath($path);
        } catch (\Throwable $e) {
            // Don't leave an unimportable file behind; a later scan would just fail on it again.
            $disk->delete($path);
            report($e);

            return response()->json(['status' => 'failed', 'message' => 'Could not read this image.'], 422);
        }

        if ($validated['location'] ?? null) {
            $image->update(['location' => $validated['location']]);
        }

        return response()->json(['status' => 'added', 'id' => $image->id], 201);
    }

    /**
     * Reuse an existing camera/film spelling when the input only differs in case or spacing,
     * so "kodak gold 200" ends up in the existing Kodak_Gold_200 folder.
     */
    private function existingSpelling(string $column, string $value): string
    {
        $normalized = ArchiveScanner::humanize($value);

        return ArchiveImage::distinctValues($column)
            ->first(fn ($existing) => strcasecmp($existing, $normalized) === 0) ?? $normalized;
    }

    public function scan(ArchiveScanner $scanner)
    {
        $result = $scanner->scan();

        $message = "Scan finished: {$result['added']} new image(s) added.";
        if ($result['invalid']) {
            $message .= ' '.count($result['invalid']).' file(s) skipped due to unexpected folder structure.';
        }

        return back()->with(
            $result['failed'] ? 'error' : 'success',
            $result['failed'] ? $message.' '.count($result['failed']).' file(s) failed to import.' : $message,
        );
    }
}
