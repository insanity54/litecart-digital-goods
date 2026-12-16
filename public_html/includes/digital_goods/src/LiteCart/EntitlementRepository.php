<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods\LiteCart;

use LiteCartDigitalGoods\Personalization;

/**
 * CRUD for lc_digital_goods_order_items (one row per purchased digital item).
 */
final class EntitlementRepository
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_FULFILLED = 'fulfilled';

    /**
     * @return array<string, mixed>|null
     */
    public static function find(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        Schema::ensure();

        $query = \database::query(
            "SELECT * FROM " . \DB_TABLE_PREFIX . "digital_goods_order_items
             WHERE id = " . (int) $id . "
             LIMIT 1;"
        );

        $row = \database::fetch($query);

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByOrderItem(int $orderItemId): ?array
    {
        if ($orderItemId <= 0) {
            return null;
        }

        Schema::ensure();

        $query = \database::query(
            "SELECT * FROM " . \DB_TABLE_PREFIX . "digital_goods_order_items
             WHERE order_item_id = " . (int) $orderItemId . "
             LIMIT 1;"
        );

        $row = \database::fetch($query);

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function findByToken(string $token): ?array
    {
        $token = strtolower(trim($token));
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }

        Schema::ensure();

        $query = \database::query(
            "SELECT * FROM " . \DB_TABLE_PREFIX . "digital_goods_order_items
             WHERE download_token = '" . \database::input($token) . "'
             LIMIT 1;"
        );

        $row = \database::fetch($query);

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function byOrder(int $orderId): array
    {
        if ($orderId <= 0) {
            return [];
        }

        Schema::ensure();

        $rows = [];
        $query = \database::query(
            "SELECT * FROM " . \DB_TABLE_PREFIX . "digital_goods_order_items
             WHERE order_id = " . (int) $orderId . "
             ORDER BY id;"
        );

        while ($row = \database::fetch($query)) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string, mixed> $product
     * @return array<string, mixed>
     */
    public static function createIfMissing(int $orderId, array $item, array $product, ?string $now = null): array
    {
        $orderItemId = (int) ($item['id'] ?? 0);
        if ($orderId <= 0 || $orderItemId <= 0) {
            throw new \InvalidArgumentException('Order and order item IDs are required.');
        }

        Schema::ensure();

        $existing = self::findByOrderItem($orderItemId);
        if ($existing !== null) {
            return $existing;
        }

        $type = (int) ($product['type'] ?? ProductRepository::TYPE_DOWNLOADABLE);
        $personalization = Personalization::extract(
            OrderSnapshot::decodeOptions($item['options'] ?? [])
        );
        $token = bin2hex(random_bytes(32));
        $now = $now ?? date('Y-m-d H:i:s');
        $status = $type === ProductRepository::TYPE_DOWNLOADABLE
            ? self::STATUS_FULFILLED
            : self::STATUS_PENDING;
        $fulfilledSql = $status === self::STATUS_FULFILLED
            ? "'" . \database::input($now) . "'"
            : "NULL";

        \database::query(
            "INSERT INTO " . \DB_TABLE_PREFIX . "digital_goods_order_items
            (order_id, order_item_id, product_id, type, status, personalization, code, download_token,
             webhook_attempts, next_retry_at, last_error, fulfilled_at, notified_at, download_count, last_download_at,
             date_created, date_updated)
            VALUES (
                " . (int) $orderId . ",
                " . (int) $orderItemId . ",
                " . (int) ($item['product_id'] ?? 0) . ",
                " . (int) $type . ",
                '" . \database::input($status) . "',
                '" . \database::input($personalization) . "',
                '',
                '" . \database::input($token) . "',
                0,
                NULL,
                NULL,
                {$fulfilledSql},
                NULL,
                0,
                NULL,
                '" . \database::input($now) . "',
                '" . \database::input($now) . "'
            );"
        );

        $row = self::find((int) \database::insert_id());
        if ($row === null) {
            throw new \RuntimeException('Could not create the digital goods entitlement.');
        }

        return $row;
    }

    public static function updatePersonalization(int $id, string $personalization, ?string $now = null): void
    {
        if ($id <= 0) {
            return;
        }

        Schema::ensure();

        $now = $now ?? date('Y-m-d H:i:s');

        \database::query(
            "UPDATE " . \DB_TABLE_PREFIX . "digital_goods_order_items SET
                personalization = '" . \database::input($personalization) . "',
                date_updated = '" . \database::input($now) . "'
            WHERE id = " . (int) $id . "
            LIMIT 1;"
        );
    }

    public static function markFulfilled(int $id, ?string $code = null, ?string $now = null): void
    {
        if ($id <= 0) {
            return;
        }

        Schema::ensure();

        $now = $now ?? date('Y-m-d H:i:s');
        $codeSql = $code !== null ? "\n                code = '" . \database::input($code) . "'," : '';

        \database::query(
            "UPDATE " . \DB_TABLE_PREFIX . "digital_goods_order_items SET
                status = '" . self::STATUS_FULFILLED . "',
                fulfilled_at = '" . \database::input($now) . "',
                next_retry_at = NULL,
                last_error = NULL,{$codeSql}
                date_updated = '" . \database::input($now) . "'
            WHERE id = " . (int) $id . "
            LIMIT 1;"
        );
    }

    public static function markWebhookFailure(int $id, int $attempts, string $error, string $nextRetryAt, ?string $now = null): void
    {
        if ($id <= 0) {
            return;
        }

        Schema::ensure();

        $now = $now ?? date('Y-m-d H:i:s');

        \database::query(
            "UPDATE " . \DB_TABLE_PREFIX . "digital_goods_order_items SET
                status = '" . self::STATUS_PENDING . "',
                webhook_attempts = " . (int) $attempts . ",
                next_retry_at = '" . \database::input($nextRetryAt) . "',
                last_error = '" . \database::input($error) . "',
                date_updated = '" . \database::input($now) . "'
            WHERE id = " . (int) $id . "
            LIMIT 1;"
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function dueWebhooks(string $now, int $limit = 25): array
    {
        Schema::ensure();

        $limit = max(1, min($limit, 200));
        $rows = [];
        $query = \database::query(
            "SELECT * FROM " . \DB_TABLE_PREFIX . "digital_goods_order_items
             WHERE type = " . ProductRepository::TYPE_WEBHOOK . "
             AND status = '" . self::STATUS_PENDING . "'
             AND (next_retry_at IS NULL OR next_retry_at <= '" . \database::input($now) . "')
             ORDER BY (next_retry_at IS NULL) DESC, next_retry_at ASC, id ASC
             LIMIT " . $limit . ";"
        );

        while ($row = \database::fetch($query)) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    public static function markNotified(array $ids, string $now): void
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));
        if ($ids === []) {
            return;
        }

        Schema::ensure();

        \database::query(
            "UPDATE " . \DB_TABLE_PREFIX . "digital_goods_order_items SET
                notified_at = '" . \database::input($now) . "',
                date_updated = '" . \database::input($now) . "'
            WHERE id IN (" . implode(',', $ids) . ");"
        );
    }

    public static function recordDownload(int $id, ?string $now = null): void
    {
        if ($id <= 0) {
            return;
        }

        Schema::ensure();

        $now = $now ?? date('Y-m-d H:i:s');

        \database::query(
            "UPDATE " . \DB_TABLE_PREFIX . "digital_goods_order_items SET
                download_count = download_count + 1,
                last_download_at = '" . \database::input($now) . "',
                date_updated = '" . \database::input($now) . "'
            WHERE id = " . (int) $id . "
            LIMIT 1;"
        );
    }

    public static function delete(int $id): void
    {
        if ($id <= 0) {
            return;
        }

        Schema::ensure();

        \database::query(
            "DELETE FROM " . \DB_TABLE_PREFIX . "digital_goods_order_items
             WHERE id = " . (int) $id . "
             LIMIT 1;"
        );
    }

    public static function deleteByOrder(int $orderId): void
    {
        if ($orderId <= 0) {
            return;
        }

        Schema::ensure();

        \database::query(
            "DELETE FROM " . \DB_TABLE_PREFIX . "digital_goods_order_items
             WHERE order_id = " . (int) $orderId . ";"
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function allWithDetails(?int $orderId = null, int $limit = 200): array
    {
        Schema::ensure();

        $limit = max(1, min($limit, 1000));
        $where = $orderId !== null && $orderId > 0 ? "WHERE dg.order_id = " . (int) $orderId : "";
        $rows = [];

        $query = \database::query(
            "SELECT dg.*,
                o.reference AS order_reference,
                o.customer_email AS order_customer_email,
                o.date_created AS order_date_created,
                oi.name AS item_name,
                oi.quantity AS item_quantity
             FROM " . \DB_TABLE_PREFIX . "digital_goods_order_items dg
             LEFT JOIN " . \DB_TABLE_PREFIX . "orders o ON o.id = dg.order_id
             LEFT JOIN " . \DB_TABLE_PREFIX . "orders_items oi ON oi.id = dg.order_item_id
             {$where}
             ORDER BY dg.id DESC
             LIMIT {$limit};"
        );

        while ($row = \database::fetch($query)) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
