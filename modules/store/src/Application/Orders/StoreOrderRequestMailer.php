<?php

namespace Modules\Store\Application\Orders;

use App\Platform\Core\Services\SettingsRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Modules\Store\Application\Settings\StoreDateTimeFormatter;
use Modules\Store\Application\Settings\StoreMoneyFormatter;
use Modules\Store\Application\Settings\StoreSettingsService;
use Modules\Store\Application\Storefront\StorefrontCatalogService;
use Modules\Store\Notifications\StoreOrderRequestNotification;
use Throwable;

/**
 * Sends an official price-quote request with full order details, product
 * images and customer contact/address information to the store manager.
 */
final readonly class StoreOrderRequestMailer
{
    public function __construct(
        private StoreSettingsService $settings,
        private StoreMoneyFormatter $money,
        private StoreDateTimeFormatter $dates,
    ) {}

    public function send(string $orderPublicId): bool
    {
        $order = DB::table('store_orders')->where('public_id', $orderPublicId)->first();
        if ($order === null) {
            return false;
        }

        $recipients = $this->recipients();
        if ($recipients === []) {
            Log::warning('Store order request email skipped: no manager email is configured.', [
                'order' => (string) $order->public_id,
            ]);

            return false;
        }

        $locale = str_starts_with(strtolower((string) ($order->locale ?? '')), 'en') ? 'en' : 'ar';
        $isEnglish = $locale === 'en';
        $currency = (string) $order->currency;
        $catalog = app(StorefrontCatalogService::class);

        $items = DB::table('store_order_items')
            ->where('order_id', $order->id)
            ->orderBy('id')
            ->get()
            ->map(function (object $item) use ($catalog, $locale, $isEnglish, $currency): array {
                $image = trim((string) ($item->image_url ?? ''));
                if ($image !== '' && ! str_starts_with($image, 'http://') && ! str_starts_with($image, 'https://')) {
                    $image = rtrim(url('/'), '/').'/'.ltrim($image, '/');
                }

                $productUrl = null;
                $productId = DB::table('store_products')->where('public_id', (string) $item->product_public_id)->value('id');
                if ($productId) {
                    try {
                        $productUrl = $catalog->productUrlById((int) $productId, $locale);
                    } catch (Throwable) {
                    }
                }

                $unitMinor = (int) ($item->unit_price_minor ?? 0);
                $lineMinor = (int) ($item->line_total_minor ?? 0);

                return [
                    'name' => (string) $item->product_name,
                    'variant' => $item->variant_name ? (string) $item->variant_name : null,
                    'sku' => $item->sku ? (string) $item->sku : null,
                    'quantity' => (int) $item->quantity,
                    'image' => $image !== '' ? $image : null,
                    'product_url' => $productUrl,
                    'unit_price' => $unitMinor <= 0
                        ? ($isEnglish ? 'Price on request' : 'السعر عند الطلب')
                        : $this->money->format($unitMinor, $currency),
                    'line_total' => $lineMinor <= 0
                        ? ($isEnglish ? 'Price on request' : 'السعر عند الطلب')
                        : $this->money->format($lineMinor, $currency),
                ];
            })
            ->all();

        $countryNames = app(\Modules\Store\Application\Shipping\ShippingRegionCatalog::class)->countries();
        $data = [
            'locale' => $locale,
            'is_english' => $isEnglish,
            'subject' => $isEnglish
                ? 'New official price quote request '.$order->order_number
                : 'طلب تسعير رسمي جديد رقم '.$order->order_number,
            'order' => [
                'number' => (string) $order->order_number,
                'status' => (string) $order->status,
                'placed_at' => $this->dates->format($order->placed_at, 'Y-m-d H:i'),
                'subtotal' => $this->money->format((int) $order->subtotal_minor, $currency),
                'total' => $this->money->format((int) $order->total_minor, $currency),
                'customer_name' => (string) $order->customer_name,
                'customer_email' => (string) ($order->customer_email ?? ''),
                'customer_phone' => (string) $order->customer_phone,
                'country' => $countryNames[strtoupper((string) $order->country_code)] ?? (string) $order->country_code,
                'governorate' => (string) ($order->governorate ?? ''),
                'city' => (string) $order->city,
                'area' => (string) ($order->area ?? ''),
                'address_line_1' => (string) $order->address_line_1,
                'address_line_2' => (string) ($order->address_line_2 ?? ''),
                'postal_code' => (string) ($order->postal_code ?? ''),
                'customer_notes' => (string) ($order->customer_notes ?? ''),
            ],
            'items' => $items,
        ];

        try {
            Notification::route('mail', $recipients)->notify(new StoreOrderRequestNotification($data));

            return true;
        } catch (Throwable $exception) {
            Log::warning('Store order request email failed.', [
                'order' => (string) $order->public_id,
                'recipients' => $recipients,
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    /** @return list<string> */
    private function recipients(): array
    {
        $settings = $this->settings->current();
        $emails = [];

        $storeEmail = trim((string) ($settings['store_email'] ?? ''));
        if ($storeEmail !== '' && filter_var($storeEmail, FILTER_VALIDATE_EMAIL)) {
            $emails[] = $storeEmail;
        }

        foreach ((array) ($settings['admin_notifications']['recipients'] ?? []) as $recipient) {
            $recipient = trim((string) $recipient);
            if ($recipient !== '' && filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                $emails[] = $recipient;
            }
        }

        try {
            $platform = app(SettingsRepository::class)->values();
            $adminEmail = trim((string) ($platform['general.admin_email'] ?? ''));
            if ($adminEmail !== '' && filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
                $emails[] = $adminEmail;
            }
        } catch (Throwable) {
        }

        $fallback = trim((string) config('mail.from.address', ''));
        if ($emails === [] && $fallback !== '' && filter_var($fallback, FILTER_VALIDATE_EMAIL)) {
            $emails[] = $fallback;
        }

        return array_values(array_unique($emails));
    }
}
