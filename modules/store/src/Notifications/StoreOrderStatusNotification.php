<?php

namespace Modules\Store\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class StoreOrderStatusNotification extends Notification
{
    use Queueable;

    /** @param list<array{product_name:string,sku:?string,quantity:int}> $items */
    public function __construct(
        private readonly string $orderNumber,
        private readonly string $status,
        private readonly ?string $message = null,
        private readonly ?string $configuredSubject = null,
        private readonly ?string $configuredBody = null,
        private readonly array $items = [],
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $label = ucfirst(str_replace('_', ' ', $this->status));

        $mail = (new MailMessage)
            ->subject($this->configuredSubject ?: "Order {$this->orderNumber}: {$label}")
            ->greeting('Hello,');

        if ($this->configuredBody !== null) {
            $mail->line($this->configuredBody);
        } elseif ($this->message !== null) {
            $mail->line("The store needs your help with order {$this->orderNumber}.")
                ->line($this->message);
        } else {
            $mail->line("Your order {$this->orderNumber} is now {$label}.");
        }

        if ($this->items !== []) {
            $mail->line('Products:');
            foreach ($this->items as $item) {
                $mail->line('• '.$item['quantity'].' × '.$item['product_name'].(! empty($item['sku']) ? ' (SKU: '.$item['sku'].')' : ''));
            }
        }

        return $mail
            ->line('This is a price quote request. Our team will contact you to confirm pricing and details.')
            ->line('Please contact the store if you need help with this order.');
    }
}
