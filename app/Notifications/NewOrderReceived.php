<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NewOrderReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Order $order) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $order = $this->order->loadMissing('items');

        $mail = (new MailMessage)
            ->subject('New Order: '.$order->order_number.' ($'.number_format($order->total, 2).')')
            ->line('A new order **'.$order->order_number.'** has been placed.')
            ->line('**Customer:** '.$order->customer_name)
            ->line('**Email:** '.$order->customer_email)
            ->when($order->customer_phone, fn ($mail) => $mail->line('**Phone:** '.$order->customer_phone))
            ->line('**Shipping to:** '.$order->shipping_address.', '.$order->postal_code.' '.$order->city.', '.$order->country)
            ->line('**Items:**');

        foreach ($order->items as $item) {
            $mail->line("{$item->quantity} × {$item->product_name} — $".number_format($item->total_price, 2));
        }

        return $mail
            ->line('**Total:** $'.number_format($order->total, 2))
            ->when($order->notes, fn ($mail) => $mail->line('**Notes:** '.$order->notes))
            ->action('View Order', route('admin.orders.show', $order));
    }

    public function toArray(object $notifiable): array
    {
        return [
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
            'total' => $this->order->total,
        ];
    }
}
