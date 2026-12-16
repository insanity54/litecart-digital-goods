<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods\LiteCart;

/**
 * Loads the order header and items into one array without depending on
 * ent_order, so the background job, cron endpoint, and checkout hook all
 * work with the same shape.
 */
final class OrderSnapshot
{
    /**
     * @return array<string, mixed>|null
     */
    public static function load(int $orderId): ?array
    {
        if ($orderId <= 0) {
            return null;
        }

        $query = \database::query(
            "SELECT * FROM " . \DB_TABLE_PREFIX . "orders
             WHERE id = " . (int) $orderId . "
             LIMIT 1;"
        );

        $order = \database::fetch($query);
        if (!is_array($order)) {
            return null;
        }

        $items = [];
        $itemsQuery = \database::query(
            "SELECT * FROM " . \DB_TABLE_PREFIX . "orders_items
             WHERE order_id = " . (int) $orderId . "
             ORDER BY priority, id;"
        );

        while ($item = \database::fetch($itemsQuery)) {
            if (!is_array($item)) {
                continue;
            }

            $item['options'] = self::decodeOptions($item['options'] ?? []);
            $items[(int) $item['id']] = $item;
        }

        $order['items'] = $items;

        return self::fromArray($order);
    }

    /**
     * @param array<string, mixed> $order
     * @return array<string, mixed>
     */
    public static function fromArray(array $order): array
    {
        $items = [];
        $itemNames = [];

        $rawItems = $order['items'] ?? [];
        if (!is_array($rawItems)) {
            $rawItems = [];
        }

        foreach ($rawItems as $item) {
            if (!is_array($item)) {
                continue;
            }

            $itemId = (int) ($item['id'] ?? 0);
            if ($itemId <= 0) {
                continue;
            }

            $item['options'] = self::decodeOptions($item['options'] ?? []);
            $items[$itemId] = $item;
            $itemNames[$itemId] = (string) ($item['name'] ?? '');
        }

        $customer = is_array($order['customer'] ?? null) ? $order['customer'] : [];
        $map = [
            'customer_email' => 'email',
            'customer_firstname' => 'firstname',
            'customer_lastname' => 'lastname',
            'customer_phone' => 'phone',
            'customer_company' => 'company',
        ];
        foreach ($map as $flatKey => $customerKey) {
            if (!isset($order[$flatKey]) || $order[$flatKey] === '') {
                $order[$flatKey] = (string) ($customer[$customerKey] ?? '');
            }
        }

        $order['items'] = $items;
        $order['item_names'] = $itemNames;

        return $order;
    }

    /**
     * @return array<string, mixed>
     */
    public static function decodeOptions(mixed $options): array
    {
        if (is_array($options)) {
            return $options;
        }

        if (!is_string($options) || trim($options) === '') {
            return [];
        }

        $decoded = json_decode($options, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        $unserialized = @unserialize($options, ['allowed_classes' => false]);
        if (is_array($unserialized)) {
            return $unserialized;
        }

        return [];
    }
}
