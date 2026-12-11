<?php

namespace Tests\Feature;

use App\Models\ArchiveImage;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\PageView;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['is_admin' => true])->save();

        return $user;
    }

    public function test_admin_sees_widgets(): void
    {
        Product::factory()->create(['name' => 'Plenty', 'stock' => 20]);
        Product::factory()->create(['name' => 'Last one', 'stock' => 1]);
        foreach (range(1, 6) as $i) {
            Order::create([
                'customer_name' => "Customer {$i}",
                'customer_email' => "c{$i}@example.com",
                'shipping_address' => 'x', 'city' => 'y', 'postal_code' => '1', 'country' => 'z',
                'subtotal' => 10, 'shipping_cost' => 5, 'total' => 15, 'status' => 'pending',
            ]);
        }
        ContactMessage::create(['name' => 'Ann', 'email' => 'a@example.com', 'message' => 'Hello there', 'is_read' => false]);
        ContactMessage::create(['name' => 'Bob', 'email' => 'b@example.com', 'message' => 'Hi', 'is_read' => true]);
        PageView::create(['session_id' => 's1', 'url' => '/']);
        PageView::create(['session_id' => 's1', 'url' => '/shop']);
        PageView::create(['session_id' => 's2', 'url' => '/']);
        $image = ArchiveImage::create(['path' => 'archive/2026/08/Nikon_FM2/Kodak_Gold_200/1.jpg', 'filename' => '1.jpg', 'year' => 2026, 'month' => 8, 'camera' => 'Nikon_FM2', 'film' => 'Kodak_Gold_200']);

        $this->actingAs($this->admin())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->has('widgets.latestOrders', 5)
                ->where('widgets.products.0.name', 'Last one')
                ->has('widgets.latestMessages', 2)
                ->where('widgets.unreadMessages', 1)
                ->where('widgets.stats.viewsToday', 3)
                ->where('widgets.stats.visitors7d', 2)
                ->has('widgets.stats.perDay', 14)
                ->where('widgets.randomImage.id', $image->id)
                ->where('widgets.randomImage.meta', '2026/08 · Nikon FM2 · Kodak Gold 200')
            );
    }

    public function test_admin_dashboard_works_when_empty(): void
    {
        $this->actingAs($this->admin())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('widgets.latestOrders', 0)
                ->where('widgets.randomImage', null)
            );
    }

    public function test_non_admin_gets_no_widgets(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Dashboard')->missing('widgets'));
    }
}
