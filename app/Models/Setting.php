<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Simple key/value store for admin-editable configuration.
 *
 * Every setting the application reads is declared in DEFAULTS so a missing
 * database row can never break a page — reads always fall back to the default
 * declared here. Values are stored as strings and cast on read.
 */
class Setting extends Model
{
    protected $guarded = [];

    /**
     * Registry of known settings with their defaults. `get()` never returns
     * null for a key listed here, even before anything has been saved.
     */
    public const DEFAULTS = [
        // Delivery charges (Taka) per delivery area.
        'delivery.inside_dhaka' => '70',
        'delivery.outside_dhaka' => '120',
        'delivery.express' => '150',
        'delivery.super_express' => '0',
        'delivery.free' => '0',

        // Company identity used on invoices and delivery labels.
        'invoice.company_name' => 'OPEN SESAME.COM LIMITED',
        'invoice.company_address' => 'Suite 2, Level 9, Rupayan Trade Center, 114 Nazrul Islam Avenue, Banglamotor, Ramna, Dhaka-1205',
        'invoice.company_phone' => '+8801826339988, +8801826339933',
        'invoice.company_email' => 'opensesamebd@gmail.com',
        'invoice.company_bin' => '004261738-0208',
        'invoice.company_mushak' => 'Mushak-6.3',
        'invoice.company_website' => 'opensesame.com.bd',
        'invoice.vat_note' => '*** VAT INCLUDED IN THE PRODUCT PRICE ***',
        'invoice.footer_note' => 'Thank you for shopping with us.',
        'invoice.terms' => '',

        // Courier integrations.
        'courier.steadfast.base_url' => 'https://portal.packzy.com/api/v1',
        'courier.steadfast.api_key' => 'ys97julfgukthikhhjovu9x92dw6bvbf',
        'courier.steadfast.secret_key' => 'j46ac25jwy0hmm6txluoar3m',

        'courier.pathao.base_url' => 'https://api-hermes.pathao.com',
        'courier.pathao.client_id' => '',
        'courier.pathao.client_secret' => '',
        'courier.pathao.username' => '',
        'courier.pathao.password' => '',
        'courier.pathao.store_id' => '',
        'courier.pathao.delivery_type' => '48',
        'courier.pathao.item_type' => '2',
        'courier.pathao.item_weight' => '0.5',
        'courier.pathao.webhook_secret' => '',

        // Analytics & conversion tracking.
        'analytics.meta.pixel_id' => '2238997253621126',
        'analytics.meta.pixel_code' => '',
        'analytics.meta.capi_enabled' => '1',
        'analytics.meta.capi_token' => '',
        'analytics.meta.test_event_code' => '',
        'analytics.ga4.measurement_id' => 'G-0C0K5XZEQF',
        'analytics.ga.measurement_id' => '',
        'analytics.google.tag_code' => '',
        'analytics.google.site_verification' => '',
        'tracking.header_scripts' => '',
        'tracking.body_scripts' => '',

        // Payment gateways.
        'payment.sslcommerz.enabled' => '0',
        'payment.sslcommerz.mode' => 'sandbox',
        'payment.sslcommerz.store_id' => '',
        'payment.sslcommerz.store_password' => '',
        'payment.sslcommerz.base_url' => '',

        'payment.nagad.enabled' => '0',
        'payment.nagad.mode' => 'sandbox',
        'payment.nagad.merchant_id' => '',
        'payment.nagad.merchant_number' => '',
        'payment.nagad.merchant_private_key' => '',
        'payment.nagad.pg_public_key' => '',
        'payment.nagad.server_ip' => '',
        'payment.nagad.base_url' => '',

        // Notification switches.
        'notification.order_confirmation' => '1',
        'notification.admin_new_order' => '1',
        'notification.admin_low_stock' => '1',
        'notification.admin_email' => '',

        // Low stock alert threshold used by the dashboard and alerts.
        'inventory.low_stock_threshold' => '5',

        // CRM: order count at which a customer counts as "repeat".
        'crm.repeat_min_orders' => '2',

        // Storefront social links. Leave a value empty to hide that icon.
        'social.facebook_url' => 'https://www.facebook.com/opensesame1',
        'social.instagram_url' => 'https://www.instagram.com/open_se_same/',
        'social.youtube_url' => '',
        'social.tiktok_url' => '',
        'social.messenger_url' => 'https://m.me/opensesame1',
        'social.whatsapp_url' => 'https://wa.me/+8801826339988',

        // Homepage SEO (Settings -> SEO). The content block renders above the footer.
        'seo.home.meta_title' => 'OpenSesame BD | Best treasures & miniature car in Bangladesh',
        'seo.home.meta_description' => 'Shop hidden treasures and miniature cars at OpenSesame BD. Real roses from ৳499, miniature cars from ৳499. Fast delivery across Bangladesh.',
        'seo.home.canonical' => '',
        'seo.home.content' => '',
    ];

    /** Request-scoped memo so a page load never queries settings twice. */
    protected static ?array $memo = null;

    /**
     * All settings merged over the declared defaults.
     */
    public static function map(): array
    {
        if (static::$memo !== null) {
            return static::$memo;
        }

        try {
            $stored = static::query()->pluck('value', 'key')->all();
        } catch (\Throwable $e) {
            // Settings table not migrated yet — fall back to defaults only.
            app_error_log('Setting Map Load', $e);
            $stored = [];
        }

        return static::$memo = array_merge(static::DEFAULTS, $stored);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = static::map()[$key] ?? null;

        return $value !== null && $value !== '' ? $value : ($default ?? (static::DEFAULTS[$key] ?? null));
    }

    /**
     * Like get(), but an explicitly saved empty string stays empty instead of
     * falling back to the default. Used for optional links (social icons)
     * where saving an empty field must hide the link.
     */
    public static function effective(string $key, mixed $default = null): mixed
    {
        $map = static::map();

        return array_key_exists($key, $map) ? $map[$key] : ($default ?? (static::DEFAULTS[$key] ?? null));
    }

    public static function bool(string $key): bool
    {
        return filter_var(static::get($key), FILTER_VALIDATE_BOOLEAN);
    }

    public static function float(string $key): float
    {
        return (float) static::get($key);
    }

    public static function int(string $key): int
    {
        return (int) static::get($key);
    }

    public static function set(string $key, mixed $value): void
    {
        static::updateOrCreate(
            ['key' => $key],
            ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value]
        );

        static::$memo = null;
    }

    /**
     * Read a sensitive value that is stored encrypted (with legacy plaintext fallback).
     */
    public static function secret(string $key, string $default = ''): string
    {
        $stored = (string) (static::map()[$key] ?? '');

        if ($stored === '') {
            return $default;
        }

        try {
            return (string) \Illuminate\Support\Facades\Crypt::decryptString($stored);
        } catch (\Throwable) {
            // Legacy plaintext value (or APP_KEY rotated): still usable.
            return $stored;
        }
    }

    /**
     * Store a sensitive value encrypted at rest. Empty value clears it.
     */
    public static function setSecret(string $key, ?string $value): void
    {
        $value = trim((string) $value);

        static::set($key, $value === '' ? '' : \Illuminate\Support\Facades\Crypt::encryptString($value));
    }

    public static function hasSecret(string $key): bool
    {
        return static::secret($key) !== '';
    }

    public static function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            static::set($key, $value);
        }
    }
}
