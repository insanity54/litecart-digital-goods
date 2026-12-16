<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods\LiteCart;

/**
 * Detects carts/orders that contain only configured digital goods products.
 *
 * Digital-only checkouts skip the shipping address fields, shipping method
 * selector, and LiteCart's address/shipping validation. Mixed carts (physical
 * plus digital) and physical-only carts keep the normal LiteCart checkout.
 */
final class DigitalCheckout
{
    /**
     * @param mixed $items Cart items or ent_order items.
     */
    public static function isDigitalOnlyItems(mixed $items): bool
    {
        if (!is_array($items) || $items === []) {
            return false;
        }

        foreach ($items as $item) {
            if (!is_array($item)) {
                return false;
            }

            $productId = (int) ($item['product_id'] ?? 0);
            if ($productId <= 0 || ProductRepository::find($productId) === null) {
                return false;
            }
        }

        return true;
    }

    public static function cartIsDigitalOnly(): bool
    {
        if (!class_exists('cart')) {
            return false;
        }

        $items = \cart::$items ?? null;

        return self::isDigitalOnlyItems($items);
    }

    /**
     * Clears any previously selected shipping method when a cart becomes
     * digital-only (for example after a physical item is removed).
     */
    public static function clearShippingSelection(): void
    {
        if (isset(\session::$data['shipping']) && is_array(\session::$data['shipping'])) {
            \session::$data['shipping']['selected'] = [];
        }
    }
}
