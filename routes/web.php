<?php

use App\Http\Controllers\AboutController;
use App\Http\Controllers\Admin\AlbumController;
use App\Http\Controllers\Admin\ArchiveController;
use App\Http\Controllers\Admin\ArchiveImageController;
use App\Http\Controllers\Admin\ContactMessageController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\PhotoController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\StatisticsController;
use App\Http\Controllers\ArchiveController as PublicArchiveController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CookieConsentController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GalleryController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ShopController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    $featuredPhotos = \App\Models\Photo::where('is_featured', true)
        ->with('album')
        ->orderBy('created_at', 'desc')
        ->limit(12)
        ->get();

    $albums = \App\Models\Album::where('is_published', true)
        ->withCount('photos')
        ->orderBy('display_order')
        ->limit(6)
        ->get();

    return Inertia::render('Welcome', [
        'featuredPhotos' => $featuredPhotos,
        'albums' => $albums,
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
    ]);
})->name('homepage');

Route::get('/dashboard', DashboardController::class)->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Admin routes
Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('albums', AlbumController::class);
    Route::resource('photos', PhotoController::class);
    Route::resource('products', ProductController::class);
    Route::resource('orders', OrderController::class)->except(['create', 'store']);
    Route::patch('orders/{order}/status', [OrderController::class, 'updateStatus'])->name('orders.update-status');
    Route::resource('settings', SettingController::class);
    Route::resource('contact-messages', ContactMessageController::class)->only(['index', 'show', 'destroy']);
    Route::patch('contact-messages/{contactMessage}/toggle-read', [ContactMessageController::class, 'toggleRead'])->name('contact-messages.toggle-read');
    Route::get('statistics', [StatisticsController::class, 'index'])->name('statistics.index');

    Route::get('archive', [ArchiveController::class, 'index'])->name('archive.index');
    Route::get('archive/images/{archiveImage}/{size}', [ArchiveController::class, 'image'])
        ->whereIn('size', ['thumbnail', 'medium', 'original'])
        ->name('archive.image');
    Route::get('archive/manage', [ArchiveImageController::class, 'index'])->name('archive.manage');
    Route::post('archive/scan', [ArchiveImageController::class, 'scan'])->name('archive.scan');
    Route::get('archive/upload', [ArchiveImageController::class, 'create'])->name('archive.create');
    Route::post('archive/upload', [ArchiveImageController::class, 'upload'])->name('archive.upload');
    Route::patch('archive/bulk', [ArchiveImageController::class, 'bulkUpdate'])->name('archive.bulk-update');
    Route::delete('archive/bulk', [ArchiveImageController::class, 'bulkDestroy'])->name('archive.bulk-destroy');
    Route::get('archive/{archiveImage}/edit', [ArchiveImageController::class, 'edit'])->name('archive.edit');
    Route::put('archive/{archiveImage}', [ArchiveImageController::class, 'update'])->name('archive.update');
});

// Cookie consent
Route::post('/cookie-consent', [CookieConsentController::class, 'store'])->name('cookie-consent.store');

// Public gallery routes
Route::prefix('gallery')->name('gallery.')->group(function () {
    Route::get('/', [GalleryController::class, 'index'])->name('index');
    Route::get('/{slug}', [GalleryController::class, 'show'])->name('show');
    Route::get('/{slug}/photo/{photo}', [GalleryController::class, 'photo'])->name('photo');
});

// Public photo archive: /archive/{year}/{month}/{camera}/{film}
Route::get('/archive/images/{archiveImage}/{size}', [PublicArchiveController::class, 'image'])
    ->whereIn('size', ['thumbnail', 'medium'])->name('archive.image');
Route::get('/archive/{year?}/{month?}/{camera?}/{film?}', [PublicArchiveController::class, 'show'])
    ->where(['year' => '\d{4}', 'month' => '\d{1,2}'])->name('archive.index');

// About page
Route::get('/about', [AboutController::class, 'index'])->name('about');

// Contact page
Route::get('/contact', [ContactController::class, 'index'])->name('contact');
Route::post('/contact', [ContactController::class, 'store'])->name('contact.store');

// Shop routes
Route::prefix('shop')->name('shop.')->group(function () {
    Route::get('/', [ShopController::class, 'index'])->name('index');
    Route::get('/{slug}', [ShopController::class, 'show'])->name('show');
});

// Cart routes
Route::prefix('cart')->name('cart.')->group(function () {
    Route::get('/', [CartController::class, 'index'])->name('index');
    Route::post('/', [CartController::class, 'store'])->name('store');
    Route::patch('/{cartItem}', [CartController::class, 'update'])->name('update');
    Route::delete('/{cartItem}', [CartController::class, 'destroy'])->name('destroy');
});

// Checkout routes
Route::prefix('checkout')->name('checkout.')->group(function () {
    Route::get('/', [CheckoutController::class, 'index'])->name('index');
    Route::post('/', [CheckoutController::class, 'store'])->name('store');
    Route::get('/success/{order}', [CheckoutController::class, 'success'])->name('success');
});

require __DIR__.'/auth.php';
