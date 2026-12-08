<?php

namespace Tests\Feature;

use App\Models\ArchiveImage;
use App\Models\User;
use App\Services\ArchiveScanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ArchiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['archive.disk' => 'local', 'archive.path' => 'archive', 'archive.cache_path' => 'archive_cache']);
    }

    private function putImage(string $path): void
    {
        Storage::disk('local')->put($path, UploadedFile::fake()->image('x.jpg', 800, 600)->getContent());
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_path_is_parsed_into_metadata(): void
    {
        $this->assertSame([
            'year' => 2026,
            'month' => 1,
            'camera' => 'Nikon FM2',
            'film' => 'Kodak Gold 200',
            'filename' => 'a.jpg',
        ], ArchiveScanner::parsePath('2026/01/Nikon_FM2/Kodak_Gold_200/a.jpg'));

        $this->assertNull(ArchiveScanner::parsePath('2026/13/Nikon_FM2/Kodak_Gold_200/a.jpg'));
        $this->assertNull(ArchiveScanner::parsePath('2026/01/Nikon_FM2/a.jpg'));
    }

    public function test_scan_imports_only_new_images(): void
    {
        $this->putImage('archive/2026/08/Hasselblad_501CM/Kodak_Portra_800/1.jpg');
        $this->putImage('archive/2026/08/Nikon_FM2/Ilford_HP5_plus/2.jpg');
        $this->putImage('archive/2026/stray.jpg');
        Storage::disk('local')->put('archive/2026/08/Nikon_FM2/Ilford_HP5_plus/notes.txt', 'x');

        $this->artisan('archive:scan')->assertSuccessful();

        $this->assertSame(2, ArchiveImage::count());
        $image = ArchiveImage::where('filename', '1.jpg')->first();
        $this->assertSame(2026, $image->year);
        $this->assertSame(8, $image->month);
        $this->assertSame('Hasselblad 501CM', $image->camera);
        $this->assertSame('Kodak Portra 800', $image->film);
        $this->assertNull($image->location);
        $this->assertSame(800, $image->width);
        Storage::disk('local')->assertExists($image->thumbnail_path);
        Storage::disk('local')->assertExists($image->medium_path);

        $image->update(['location' => 'Bratislava']);
        $this->putImage('archive/2026/01/Nikon_FM2/Kodak_Gold_200/3.jpg');

        $this->artisan('archive:scan')->assertSuccessful();

        $this->assertSame(3, ArchiveImage::count());
        $this->assertSame('Bratislava', $image->fresh()->location);
    }

    public function test_archive_defaults_to_private_disk(): void
    {
        $this->assertSame('local', (require config_path('archive.php'))['disk']);
    }

    public function test_same_name_with_different_extensions_get_separate_previews(): void
    {
        $this->putImage('archive/2026/08/Nikon_FM2/Ilford_HP5_plus/frame01.jpg');
        $this->putImage('archive/2026/08/Nikon_FM2/Ilford_HP5_plus/frame01.png');

        $this->artisan('archive:scan')->assertSuccessful();

        $this->assertSame(2, ArchiveImage::distinct()->count('thumbnail_path'));
        $this->assertSame(2, ArchiveImage::distinct()->count('medium_path'));
    }

    public function test_scan_works_with_archive_at_disk_root(): void
    {
        config(['archive.path' => '']);
        $this->putImage('2026/08/Nikon_FM2/Ilford_HP5_plus/a.jpg');

        $this->artisan('archive:scan')->assertSuccessful();
        // Second scan must not pick up the generated previews as archive images.
        $this->artisan('archive:scan')->assertSuccessful();

        $this->assertSame(1, ArchiveImage::count());
        $this->assertSame(2026, ArchiveImage::first()->year);
    }

    public function test_search_treats_like_wildcards_literally(): void
    {
        $this->putImage('archive/2026/08/Nikon_FM2/Ilford_HP5_plus/IMG_01.jpg');
        $this->putImage('archive/2026/08/Nikon_FM2/Ilford_HP5_plus/IMGX01.jpg');
        $this->artisan('archive:scan');

        $this->assertSame(['IMG_01.jpg'], ArchiveImage::filter(['search' => 'IMG_01'])->pluck('filename')->all());
        $this->assertSame(0, ArchiveImage::filter(['search' => '%'])->count());
    }

    public function test_edit_previous_and_next_respect_filters(): void
    {
        foreach (['1', '2', '3', '4'] as $name) {
            $this->putImage("archive/2026/08/Nikon_FM2/Ilford_HP5_plus/{$name}.jpg");
        }
        $this->artisan('archive:scan');
        $images = ArchiveImage::orderBy('path')->get();
        $images[1]->update(['location' => 'Vienna']);

        $this->actingAs($this->admin())
            ->get(route('admin.archive.edit', ['archiveImage' => $images[0], 'location' => '__none__']))
            ->assertInertia(fn ($page) => $page
                ->where('previousId', null)
                ->where('nextId', $images[2]->id)
                ->where('filters.location', '__none__'));
    }

    private function uploadPayload(array $overrides = []): array
    {
        return array_merge([
            'year' => 2026,
            'month' => 9,
            'camera' => 'Leica M6',
            'film' => 'Kodak Tri-X 400',
            'location' => '',
            'image' => UploadedFile::fake()->image('roll 1/frame 01.jpg', 800, 600),
        ], $overrides);
    }

    public function test_upload_stores_file_in_archive_folder_and_imports_it(): void
    {
        $this->actingAs($this->admin())
            ->postJson(route('admin.archive.upload'), $this->uploadPayload(['location' => 'Lisbon']))
            ->assertCreated()
            ->assertJsonPath('status', 'added');

        Storage::disk('local')->assertExists('archive/2026/09/Leica_M6/Kodak_Tri-X_400/frame 01.jpg');
        $image = ArchiveImage::sole();
        $this->assertSame(['Leica M6', 'Kodak Tri-X 400', 9, 'Lisbon'], [$image->camera, $image->film, $image->month, $image->location]);
        Storage::disk('local')->assertExists($image->thumbnail_path);
    }

    public function test_upload_reuses_existing_camera_and_film_spelling(): void
    {
        $this->putImage('archive/2026/08/Nikon_FM2/Kodak_Gold_200/a.jpg');
        $this->artisan('archive:scan');

        $this->actingAs($this->admin())
            ->postJson(route('admin.archive.upload'), $this->uploadPayload([
                'month' => 8, 'camera' => 'nikon  fm2', 'film' => 'KODAK GOLD 200',
            ]))
            ->assertCreated();

        Storage::disk('local')->assertExists('archive/2026/08/Nikon_FM2/Kodak_Gold_200/frame 01.jpg');
        $this->assertSame(['Nikon FM2'], ArchiveImage::distinctValues('camera')->all());
    }

    public function test_upload_skips_existing_file(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->postJson(route('admin.archive.upload'), $this->uploadPayload())->assertCreated();

        $this->actingAs($admin)
            ->postJson(route('admin.archive.upload'), $this->uploadPayload())
            ->assertStatus(409)
            ->assertJsonPath('status', 'exists');
        $this->assertSame(1, ArchiveImage::count());
    }

    public function test_upload_rejects_path_traversal_and_non_images(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)
            ->postJson(route('admin.archive.upload'), $this->uploadPayload(['camera' => '../../etc']))
            ->assertJsonValidationErrors('camera');
        $this->actingAs($admin)
            ->postJson(route('admin.archive.upload'), $this->uploadPayload(['image' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]))
            ->assertJsonValidationErrors('image');

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_unreadable_upload_is_removed(): void
    {
        $fake = UploadedFile::fake()->createWithContent('broken.jpg', "\xFF\xD8\xFF\xE0 not really a jpeg");

        $this->actingAs($this->admin())
            ->postJson(route('admin.archive.upload'), $this->uploadPayload(['image' => $fake]))
            ->assertStatus(422)
            ->assertJsonPath('status', 'failed');

        $this->assertSame(0, ArchiveImage::count());
        $this->assertSame([], Storage::disk('local')->allFiles('archive'));
    }

    public function test_upload_requires_admin(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => false]))
            ->postJson(route('admin.archive.upload'), $this->uploadPayload())
            ->assertForbidden();
    }

    public function test_archive_requires_admin(): void
    {
        foreach (['/admin/archive', '/admin/archive/manage', '/admin/archive/upload'] as $url) {
            $this->get($url)->assertRedirect('/login');
            $this->actingAs(User::factory()->create(['is_admin' => false]))->get($url)->assertForbidden();
            $this->actingAs($this->admin())->get($url)->assertOk();
            auth()->logout();
        }
    }

    public function test_images_are_served_only_to_admin(): void
    {
        $this->putImage('archive/2026/08/Nikon_FM2/Ilford_HP5_plus/1.jpg');
        $this->artisan('archive:scan');
        $image = ArchiveImage::first();

        $this->get(route('admin.archive.image', [$image, 'thumbnail']))->assertRedirect('/login');
        $this->actingAs($this->admin())->get(route('admin.archive.image', [$image, 'thumbnail']))->assertOk();
    }

    public function test_archive_can_be_filtered(): void
    {
        $this->putImage('archive/2026/08/Hasselblad_501CM/Kodak_Portra_800/1.jpg');
        $this->putImage('archive/2026/01/Nikon_FM2/Kodak_Gold_200/2.jpg');
        $this->artisan('archive:scan');

        $this->actingAs($this->admin())
            ->get('/admin/archive?camera=Nikon+FM2')
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Archive/Index')
                ->has('images.data', 1)
                ->where('images.data.0.film', 'Kodak Gold 200'));
    }

    public function test_admin_can_edit_and_bulk_update_location(): void
    {
        $this->putImage('archive/2026/08/Nikon_FM2/Ilford_HP5_plus/1.jpg');
        $this->putImage('archive/2026/08/Nikon_FM2/Ilford_HP5_plus/2.jpg');
        $this->artisan('archive:scan');
        [$a, $b] = ArchiveImage::orderBy('path')->get();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->put(route('admin.archive.update', $a), ['location' => 'Vienna', 'title' => 'Tram', 'description' => null])
            ->assertSessionHasNoErrors();
        $this->assertSame('Vienna', $a->fresh()->location);

        $this->actingAs($admin)
            ->patch(route('admin.archive.bulk-update'), ['ids' => [$a->id, $b->id], 'location' => 'Prague'])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, ArchiveImage::where('location', 'Prague')->count());
    }

    public function test_bulk_delete_removes_files_previews_rows_and_empty_folders(): void
    {
        $this->putImage('archive/2026/08/Nikon_FM2/Ilford_HP5_plus/1.jpg');
        $this->putImage('archive/2026/08/Nikon_FM2/Ilford_HP5_plus/2.jpg');
        $this->putImage('archive/2026/08/Nikon_FM2/Kodak_Gold_200/3.jpg');
        $this->artisan('archive:scan');
        [$a, $b, $c] = ArchiveImage::orderBy('path')->get();
        $disk = Storage::disk('local');

        $this->actingAs($this->admin())
            ->delete(route('admin.archive.bulk-destroy'), ['ids' => [$a->id, $c->id]])
            ->assertSessionHasNoErrors();

        $this->assertSame([$b->id], ArchiveImage::pluck('id')->all());
        foreach ([$a, $c] as $deleted) {
            $disk->assertMissing([$deleted->path, $deleted->thumbnail_path, $deleted->medium_path]);
        }
        $disk->assertExists([$b->path, $b->thumbnail_path, $b->medium_path]);

        // Kodak folder emptied, Ilford still has 2.jpg.
        $disk->assertMissing('archive/2026/08/Nikon_FM2/Kodak_Gold_200');
        $disk->assertMissing('archive_cache/thumbnails/2026/08/Nikon_FM2/Kodak_Gold_200');
        $disk->assertExists('archive/2026/08/Nikon_FM2/Ilford_HP5_plus');

        $disk->put('archive/2026/08/Nikon_FM2/Ilford_HP5_plus/.DS_Store', 'x');
        $this->actingAs($this->admin())
            ->delete(route('admin.archive.bulk-destroy'), ['ids' => [$b->id]]);

        // Pruning walks up to, but not including, the roots.
        $disk->assertMissing('archive/2026');
        $disk->assertMissing('archive_cache/medium/2026');
        $disk->assertExists('archive');
        $disk->assertExists('archive_cache/medium');
    }

    public function test_bulk_delete_requires_admin(): void
    {
        $this->putImage('archive/2026/08/Nikon_FM2/Ilford_HP5_plus/1.jpg');
        $this->artisan('archive:scan');
        $image = ArchiveImage::first();

        $this->actingAs(User::factory()->create())
            ->delete(route('admin.archive.bulk-destroy'), ['ids' => [$image->id]])
            ->assertForbidden();

        $this->assertNotNull($image->fresh());
        Storage::disk('local')->assertExists($image->path);
    }
}
