<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods;

/**
 * Writes digital-goods failures into LiteCart's configured error log
 * (public_html/logs/errors.log when error_log points there).
 */
final class Logger
{
    /**
     * @param array<string, mixed> $context
     */
    public static function error(string $message, array $context = []): void
    {
        $line = '[digital_goods] ' . $message;

        if ($context !== []) {
            $encoded = json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($encoded !== false) {
                $line .= ' ' . $encoded;
            }
        }

        error_log($line);
    }
}
