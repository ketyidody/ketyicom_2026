<?php

namespace Tests\Feature;

use App\Models\ArchiveImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicArchiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['archive.disk' => 'local', 'archive.path' => 'archive', 'archive.cache_path' => 'archive_cache']);

        foreach ([
            '2026/08/Nikon_FM2/Kodak_Gold_200/1.jpg',
            '2026/08/Nikon_FM2/Ilford_HP5_plus/2.jpg',
            '2026/08/Hasselblad_501CM/Kodak_Portra_800/3.jpg',
            '2026/01/Nikon_FM2/Kodak_Gold_200/4.jpg',
            '2025/06/Olympus_XA/Kodak_Gold_200/5.jpg',
        ] as $path) {
            Storage::disk('local')->put("archive/{$path}", UploadedFile::fake()->image('x.jpg', 800, 600)->getContent());
        }
        $this->artisan('archive:scan');
    }

    public function test_root_lists_years_as_categories(): void
    {
        $this->get('/archive')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Archive/Index')
                ->where('nextLevel', 'year')
                ->where('showPhotos', false)
                ->where('total', 5)
                ->where('categories.0.label', '2026')
                ->where('categories.0.count', 4)
                ->where('categories.0.url', route('archive.index', [2026]))
                ->where('categories.1.label', '2025'));
    }

    public function test_nested_categories_and_breadcrumbs(): void
    {
        $this->get('/archive/2026/08')
            ->assertInertia(fn ($page) => $page
                ->where('nextLevel', 'camera')
                ->has('categories', 2)
                ->where('categories.0.label', 'Hasselblad 501CM')
                ->where('categories.1.url', url('/archive/2026/08/Nikon_FM2'))
                ->where('breadcrumbs.2.label', 'August'));

        $this->get('/archive/2026/08/Nikon_FM2/Kodak_Gold_200')
            ->assertInertia(fn ($page) => $page
                ->where('nextLevel', null)
                ->where('showPhotos', true)
                ->has('photos.data', 1)
                ->where('photos.data.0.camera', 'Nikon FM2'));
    }

    public function test_show_all_photos_of_a_category(): void
    {
        $this->get('/archive/2026?view=photos')
            ->assertInertia(fn ($page) => $page
                ->where('showPhotos', true)
                ->has('photos.data', 4)
                ->where('categories', []));
    }

    public function test_unknown_category_is_404(): void
    {
        $this->get('/archive/2024')->assertNotFound();
        $this->get('/archive/2026/13')->assertNotFound();
        $this->get('/archive/2026/08/Leica_M6')->assertNotFound();
    }

    public function test_facets_only_offer_options_with_results(): void
    {
        $this->get('/archive?camera=Nikon+FM2')
            ->assertInertia(fn ($page) => $page
                ->where('showPhotos', true)
                ->has('photos.data', 3)
                // Films narrowed by the camera; cameras not narrowed by themselves.
                ->where('facets.film', fn ($films) => collect($films)->pluck('value')->all() === ['Ilford HP5 plus', 'Kodak Gold 200'])
                ->where('facets.camera', fn ($cameras) => count($cameras) === 3)
                ->where('facets.year', fn ($years) => collect($years)->pluck('value')->all() === [2026]));

        // Inside a category, its dimension is not a filter and options follow the category.
        $this->get('/archive/2025')
            ->assertInertia(fn ($page) => $page
                ->missing('facets.year')
                ->where('facets.camera', fn ($cameras) => collect($cameras)->pluck('value')->all() === ['Olympus XA']));
    }

    public function test_categories_view_respects_filters_and_keeps_them_in_links(): void
    {
        $this->get('/archive?film=Kodak+Gold+200&view=categories')
            ->assertInertia(fn ($page) => $page
                ->where('showPhotos', false)
                ->where('categories.0.count', 2)
                ->where('categories.0.url', url('/archive/2026').'?film=Kodak%20Gold%20200&view=categories'));
    }

    public function test_load_more_returns_json_page(): void
    {
        $this->getJson('/archive?view=photos&page=1')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonMissingPath('data.0.path')
            ->assertJsonPath('data.0.medium_url', route('archive.image', [ArchiveImage::orderBy('path')->first(), 'medium']));
    }

    public function test_previews_are_public_but_originals_are_not(): void
    {
        $image = ArchiveImage::first();

        $this->get(route('archive.image', [$image, 'medium']))->assertOk();
        $this->get("/archive/images/{$image->id}/original")->assertNotFound();
        $this->get(route('admin.archive.image', [$image, 'original']))->assertRedirect('/login');
    }
}
