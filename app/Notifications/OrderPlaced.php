<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrderPlaced extends Notification implements ShouldQueue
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
            ->subject('Order Confirmation: '.$order->order_number)
            ->greeting('Thank you for your order, '.$order->customer_name.'!')
            ->line('We have received your order **'.$order->order_number.'** and will process it shortly.')
            ->line('**Items:**');

        foreach ($order->items as $item) {
            $mail->line("{$item->quantity} × {$item->product_name} — $".number_format($item->total_price, 2));
        }

        return $mail
            ->line('**Subtotal:** $'.number_format($order->subtotal, 2))
            ->line('**Shipping:** $'.number_format($order->shipping_cost, 2))
            ->line('**Total:** $'.number_format($order->total, 2))
            ->line('**Shipping to:** '.$order->shipping_address.', '.$order->postal_code.' '.$order->city.', '.$order->country)
            ->line('We will let you know once your order has been shipped.');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'order_id' => $this->order->id,
            'order_number' => $this->order->order_number,
        ];
    }
}
