<?php

use App\Http\Controllers\Admin\ArchiveController as AdminArchiveController;
use App\Http\Controllers\Api\V1\ArchiveController;
use App\Http\Controllers\Api\V1\AuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('auth/token', [AuthController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('auth.token');

    // Authorized by the URL signature, so image views (e.g. AsyncImage) need no headers.
    Route::get('archive/photos/{archiveImage}/image/{size}', [AdminArchiveController::class, 'image'])
        ->whereIn('size', ['thumbnail', 'medium', 'original'])
        ->middleware('signed')
        ->name('archive.photos.image');

    Route::middleware(['auth:sanctum', 'admin', 'throttle:120,1'])->group(function () {
        Route::get('auth/user', [AuthController::class, 'show'])->name('auth.user');
        Route::delete('auth/token', [AuthController::class, 'destroy'])->name('auth.logout');

        Route::middleware('abilities:archive:read')->prefix('archive')->name('archive.')->group(function () {
            Route::get('years', [ArchiveController::class, 'years'])->name('years');
            Route::get('years/{year}/photos', [ArchiveController::class, 'photosForYear'])
                ->whereNumber('year')->name('years.photos');
            Route::get('years/{year}/months', [ArchiveController::class, 'months'])
                ->whereNumber('year')->name('months');
            Route::get('years/{year}/months/{month}/photos', [ArchiveController::class, 'photosForMonth'])
                ->whereNumber(['year', 'month'])->name('months.photos');

            Route::get('cameras', [ArchiveController::class, 'cameras'])->name('cameras');
            Route::get('cameras/{camera}/photos', [ArchiveController::class, 'photosForCamera'])
                ->where('camera', '.+')->name('cameras.photos');

            Route::get('films', [ArchiveController::class, 'films'])->name('films');
            Route::get('films/{film}/photos', [ArchiveController::class, 'photosForFilm'])
                ->where('film', '.+')->name('films.photos');

            Route::get('locations', [ArchiveController::class, 'locations'])->name('locations');
            Route::get('locations/{location}/photos', [ArchiveController::class, 'photosForLocation'])
                ->where('location', '.+')->name('locations.photos');

            Route::get('photos', [ArchiveController::class, 'photos'])->name('photos');
            Route::get('filters', [ArchiveController::class, 'filters'])->name('filters');
        });
    });
});
