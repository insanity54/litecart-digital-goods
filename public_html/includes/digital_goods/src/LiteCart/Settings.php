<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods\LiteCart;

/**
 * Reads the om_digital_goods module settings from LiteCart's modules table.
 *
 * The order module UI stores settings as JSON in lc_modules, so the
 * background job and admin app can use the same values without depending on
 * the module loader.
 */
final class Settings
{
    /** @var array<string, mixed>|null */
    private static ?array $cache = null;

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'status' => '1',
            'priority' => '0',
            'webhook_url' => '',
            'webhook_token' => '',
            'deliver_code' => '0',
            'cron_key' => '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function current(bool $refresh = false): array
    {
        if (self::$cache !== null && !$refresh) {
            return self::$cache;
        }

        $stored = [];
        $query = \database::query(
            "SELECT settings FROM " . \DB_TABLE_PREFIX . "modules
             WHERE module_id = 'om_digital_goods' AND type = 'order'
             LIMIT 1;"
        );

        if ($row = \database::fetch($query)) {
            $decoded = json_decode((string) ($row['settings'] ?? ''), true);
            if (is_array($decoded)) {
                $stored = $decoded;
            }
        }

        /** @var array<string, mixed> $merged */
        $merged = array_merge(self::defaults(), $stored);
        self::$cache = $merged;

        return $merged;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $settings = self::current();

        return array_key_exists($key, $settings) ? $settings[$key] : $default;
    }

    public static function isEnabled(): bool
    {
        return self::isTruthy(self::get('status', '0'));
    }

    public static function deliverCodeEnabled(): bool
    {
        return self::isTruthy(self::get('deliver_code', '0'));
    }

    public static function isTruthy(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 'active', 'enabled', 'on', 'true', 'yes'], true);
    }

    public static function resetCache(): void
    {
        self::$cache = null;
    }
}
