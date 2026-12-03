<?php

namespace Tests\Feature;

use App\Models\ArchiveImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ArchiveApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['archive.disk' => 'local', 'archive.path' => 'archive', 'archive.cache_path' => 'archive_cache']);

        foreach ([
            '2026/01/Nikon_FM2/Kodak_Gold_200/a.jpg',
            '2026/08/Nikon_FM2/Ilford_HP5_plus/b.jpg',
            '2026/08/Hasselblad_501CM/Kodak_Portra_800/c.jpg',
            '2025/12/Hasselblad_501CM/Kodak_Portra_800/d.jpg',
        ] as $path) {
            Storage::disk('local')->put("archive/{$path}", UploadedFile::fake()->image('x.jpg', 300, 200)->getContent());
        }
        $this->artisan('archive:scan');
        ArchiveImage::where('filename', 'b.jpg')->update(['location' => 'Old Town / Bratislava']);
    }

    private function actingAsAdmin(array $abilities = ['archive:read']): void
    {
        Sanctum::actingAs(User::factory()->create(['is_admin' => true]), $abilities);
    }

    public function test_admin_can_get_a_token_and_use_it(): void
    {
        User::factory()->create(['email' => 'admin@example.com', 'password' => 'secret123', 'is_admin' => true]);

        $token = $this->postJson('/api/v1/auth/token', [
            'email' => 'admin@example.com',
            'password' => 'secret123',
            'device_name' => 'iPhone',
        ])->assertCreated()->json('token');

        $this->withToken($token)->getJson('/api/v1/archive/years')->assertOk();

        $this->withToken($token)->deleteJson('/api/v1/auth/token')->assertNoContent();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_token_is_refused_for_wrong_password_or_non_admin(): void
    {
        User::factory()->create(['email' => 'admin@example.com', 'password' => 'secret123', 'is_admin' => true]);
        User::factory()->create(['email' => 'user@example.com', 'password' => 'secret123', 'is_admin' => false]);

        $this->postJson('/api/v1/auth/token', ['email' => 'admin@example.com', 'password' => 'nope', 'device_name' => 'x'])
            ->assertUnprocessable();
        $this->postJson('/api/v1/auth/token', ['email' => 'user@example.com', 'password' => 'secret123', 'device_name' => 'x'])
            ->assertUnprocessable();
    }

    public function test_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/archive/years')->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create(['is_admin' => false]), ['archive:read']);
        $this->getJson('/api/v1/archive/years')->assertForbidden();
    }

    public function test_token_without_archive_ability_is_rejected(): void
    {
        $this->actingAsAdmin([]);
        $this->getJson('/api/v1/archive/years')->assertForbidden();
    }

    public function test_years_and_months(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/v1/archive/years')->assertExactJson(['data' => [
            ['year' => 2026, 'photo_count' => 3],
            ['year' => 2025, 'photo_count' => 1],
        ]]);

        $this->getJson('/api/v1/archive/years/2026/months')->assertExactJson(['data' => [
            ['year' => 2026, 'month' => 1, 'name' => 'January', 'photo_count' => 1],
            ['year' => 2026, 'month' => 8, 'name' => 'August', 'photo_count' => 2],
        ]]);
    }

    public function test_photos_for_month_camera_film_and_location(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/v1/archive/years/2026/months/8/photos')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2);

        $this->getJson('/api/v1/archive/cameras/Hasselblad%20501CM/photos')->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/archive/films/Kodak%20Gold%20200/photos')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.filename', 'a.jpg');
        $this->getJson('/api/v1/archive/locations/'.rawurlencode('Old Town / Bratislava').'/photos')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.filename', 'b.jpg');
    }

    public function test_photos_for_year(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/v1/archive/years/2026/photos')
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.year', 2026)
            ->assertJsonPath('meta.total', 3);
        $this->getJson('/api/v1/archive/years/1999/photos')->assertJsonCount(0, 'data');
    }

    public function test_all_photos_without_filters(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/v1/archive/photos')
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('meta.total', 4);
    }

    public function test_photos_filter_combines_criteria_and_paginates(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/v1/archive/photos?camera=Hasselblad%20501CM&year=2026')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.filename', 'c.jpg');

        $this->getJson('/api/v1/archive/photos?per_page=3')
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.last_page', 2);

        $this->getJson('/api/v1/archive/photos?month=13')->assertUnprocessable();
    }

    public function test_lists_cameras_films_locations(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/v1/archive/cameras')->assertExactJson(['data' => [
            ['name' => 'Hasselblad 501CM', 'photo_count' => 2],
            ['name' => 'Nikon FM2', 'photo_count' => 2],
        ]]);
        $this->getJson('/api/v1/archive/films')->assertJsonCount(3, 'data');
        $this->getJson('/api/v1/archive/locations')->assertExactJson(['data' => [
            ['name' => 'Old Town / Bratislava', 'photo_count' => 1],
        ]]);
    }

    public function test_filter_options_narrow_by_the_other_selections(): void
    {
        $this->actingAsAdmin();
        $portra = ArchiveImage::where('filename', 'c.jpg')->value('film');
        $names = fn ($response, string $key) => collect($response->json("data.{$key}"))->pluck('name')->all();

        $nikon = $this->getJson('/api/v1/archive/filters?camera=Nikon%20FM2')->assertOk();
        $this->assertCount(2, $nikon->json('data.films'));
        $this->assertNotContains($portra, $names($nikon, 'films'));
        $this->assertSame(['Hasselblad 501CM', 'Nikon FM2'], $names($nikon, 'cameras'), 'own filter is ignored');
        $this->assertSame(['Old Town / Bratislava'], $names($nikon, 'locations'));

        $this->getJson('/api/v1/archive/filters?film='.urlencode($portra).'&year=2026')
            ->assertJsonPath('data.cameras', [['name' => 'Hasselblad 501CM', 'photo_count' => 1]])
            ->assertJsonPath('data.locations', []);

        $this->getJson('/api/v1/archive/filters?location=Old%20Town%20%2F%20Bratislava')
            ->assertJsonPath('data.cameras', [['name' => 'Nikon FM2', 'photo_count' => 1]]);

        $this->getJson('/api/v1/archive/filters?month=13')->assertUnprocessable();
    }

    public function test_signed_image_urls_are_stable_between_requests(): void
    {
        $this->travelTo(now()->startOfHour()->addMinutes(10));
        $this->actingAsAdmin();
        $first = $this->getJson('/api/v1/archive/photos')->json('data.0.images');

        $this->travel(5)->minutes();
        $second = $this->getJson('/api/v1/archive/photos')->json('data.0.images');

        $this->assertSame($first, $second);
        $this->assertGreaterThanOrEqual(now()->addMinutes(55)->timestamp, strtotime($second['expires_at']));
    }

    public function test_signed_image_urls_work_without_token_and_reject_tampering(): void
    {
        $this->actingAsAdmin();
        $url = $this->getJson('/api/v1/archive/years/2026/months/1/photos')->json('data.0.images.thumbnail');

        $this->app['auth']->forgetGuards();
        $this->get($url)->assertOk();
        $this->get(preg_replace('/signature=\w+/', 'signature='.str_repeat('0', 64), $url))->assertForbidden();
        $this->get(strtok($url, '?'))->assertForbidden();
    }
}
