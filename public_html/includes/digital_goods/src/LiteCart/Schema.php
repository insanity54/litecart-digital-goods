<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods\LiteCart;

/**
 * LiteCart has no migration runner for add-ons, so the custom tables are
 * created lazily with CREATE TABLE IF NOT EXISTS.
 */
final class Schema
{
    private static bool $ensured = false;

    public static function ensure(): void
    {
        if (self::$ensured) {
            return;
        }

        $prefix = \DB_TABLE_PREFIX;

        \database::query(
            "CREATE TABLE IF NOT EXISTS `{$prefix}digital_goods_products` (
                `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                `product_id` INT(11) UNSIGNED NOT NULL,
                `type` TINYINT(1) UNSIGNED NOT NULL DEFAULT '1',
                `archive_path` VARCHAR(255) NOT NULL DEFAULT '',
                `archive_filename` VARCHAR(255) NOT NULL DEFAULT '',
                `archive_sha256` CHAR(64) NOT NULL DEFAULT '',
                `archive_size` BIGINT(20) UNSIGNED NOT NULL DEFAULT '0',
                `date_updated` DATETIME NOT NULL,
                `date_created` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `product_id` (`product_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;"
        );

        \database::query(
            "CREATE TABLE IF NOT EXISTS `{$prefix}digital_goods_order_items` (
                `id` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                `order_id` INT(11) UNSIGNED NOT NULL,
                `order_item_id` INT(11) UNSIGNED NOT NULL,
                `product_id` INT(11) UNSIGNED NOT NULL DEFAULT '0',
                `type` TINYINT(1) UNSIGNED NOT NULL DEFAULT '1',
                `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
                `personalization` TEXT NULL,
                `code` VARCHAR(64) NOT NULL DEFAULT '',
                `download_token` CHAR(64) NOT NULL DEFAULT '',
                `webhook_attempts` INT(11) UNSIGNED NOT NULL DEFAULT '0',
                `next_retry_at` DATETIME NULL,
                `last_error` TEXT NULL,
                `fulfilled_at` DATETIME NULL,
                `notified_at` DATETIME NULL,
                `download_count` INT(11) UNSIGNED NOT NULL DEFAULT '0',
                `last_download_at` DATETIME NULL,
                `date_created` DATETIME NOT NULL,
                `date_updated` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `order_item_id` (`order_item_id`),
                UNIQUE KEY `download_token` (`download_token`),
                KEY `order_id` (`order_id`),
                KEY `status_next_retry` (`status`, `next_retry_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;"
        );

        self::$ensured = true;
    }

    public static function reset(): void
    {
        self::$ensured = false;
    }
}
