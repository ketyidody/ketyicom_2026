<?php

namespace Tests\Feature;

use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Notifications\NewOrderReceived;
use App\Notifications\OrderPlaced;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrderNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function checkout(int $stockAtCheckout = 10)
    {
        $product = Product::factory()->create(['stock' => 10, 'price' => 20, 'is_available' => true]);

        $sessionId = Str::random(40);
        CartItem::create([
            'session_id' => $sessionId,
            'product_id' => $product->id,
            'quantity' => 2,
            'price' => 20,
        ]);

        $product->update(['stock' => $stockAtCheckout]);

        return $this->withCookie(config('session.cookie'), $sessionId)->post(route('checkout.store'), [
            'customer_name' => 'Jane Doe',
            'customer_email' => 'jane@example.com',
            'shipping_address' => 'Main St 1',
            'city' => 'Bratislava',
            'postal_code' => '81101',
            'country' => 'Slovakia',
            'customer_phone' => '',
            'notes' => '',
        ]);
    }

    public function test_order_sends_customer_confirmation_and_admin_alert(): void
    {
        Notification::fake();

        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $regular = User::factory()->create();

        $this->checkout()->assertSessionHasNoErrors()->assertSessionMissing('error');

        $order = Order::firstOrFail();

        Notification::assertSentOnDemand(OrderPlaced::class, function ($notification, $channels, AnonymousNotifiable $notifiable) use ($order) {
            return $notification->order->is($order)
                && array_key_exists('jane@example.com', $notifiable->routes['mail']);
        });
        Notification::assertSentTo($admin, NewOrderReceived::class, fn ($n) => $n->order->is($order));
        Notification::assertNotSentTo($regular, NewOrderReceived::class);
    }

    public function test_failed_order_sends_no_notifications(): void
    {
        Notification::fake();

        $this->checkout(stockAtCheckout: 1);

        $this->assertSame(0, Order::count());
        Notification::assertNothingSent();
    }

    public function test_mails_render(): void
    {
        $order = Order::create([
            'customer_name' => 'Jane Doe',
            'customer_email' => 'jane@example.com',
            'shipping_address' => 'Main St 1',
            'city' => 'Bratislava',
            'postal_code' => '81101',
            'country' => 'Slovakia',
            'subtotal' => 40,
            'shipping_cost' => 5,
            'total' => 45,
            'status' => 'pending',
        ]);
        $order->items()->create([
            'product_id' => Product::factory()->create()->id,
            'product_name' => 'Sunset Print',
            'quantity' => 2,
            'unit_price' => 20,
            'total_price' => 40,
        ]);

        $customerMail = (string) (new OrderPlaced($order))->toMail(new AnonymousNotifiable)->render();
        $adminMail = (string) (new NewOrderReceived($order))->toMail(new AnonymousNotifiable)->render();

        foreach ([$customerMail, $adminMail] as $html) {
            $this->assertStringContainsString($order->order_number, $html);
            $this->assertStringContainsString('Sunset Print', $html);
            $this->assertStringContainsString('45.00', $html);
        }
        $this->assertStringContainsString(route('admin.orders.show', $order), $adminMail);
    }
}
