<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods;

/**
 * Reads the buyer's personalization text from order item options.
 *
 * The product-page vMod submits the value as
 * options[Digital Goods Personalization]. Other keys are also accepted so
 * orders created before the vMod was installed, or edited in the admin,
 * continue to work.
 */
final class Personalization
{
    public const OPTION_KEY = 'Digital Goods Personalization';

    /** @var list<string> */
    private const ACCEPTED_KEYS = [
        'digital goods personalization',
        'digital_goods_personalization',
        'dg_personalization',
        'personalization',
        'personalisation',
    ];

    /**
     * @param array<string|int, mixed> $options
     */
    public static function extract(array $options): string
    {
        foreach ($options as $key => $value) {
            $normalized = strtolower(trim((string) $key));

            if (
                !in_array($normalized, self::ACCEPTED_KEYS, true)
                && !str_contains($normalized, 'personaliz')
                && !str_contains($normalized, 'personalisation')
            ) {
                continue;
            }

            if (is_array($value)) {
                $value = implode(', ', array_map(static fn (mixed $item): string => is_scalar($item) ? (string) $item : '', $value));
            }

            if (!is_scalar($value)) {
                continue;
            }

            $text = trim((string) $value);
            if ($text !== '') {
                return $text;
            }
        }

        return '';
    }
}
