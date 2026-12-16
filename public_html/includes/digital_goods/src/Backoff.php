<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods;

/**
 * Retrieval backoff for failed webhook deliveries.
 *
 * The delay grows exponentially (5s, 10s, 20s, 40s, ...) and is capped at
 * one minute, as required by the add-on specification.
 */
final class Backoff
{
    public const INITIAL_SECONDS = 5;
    public const MAX_SECONDS = 60;

    /**
     * @param int $attempt The number of attempts already made (1 = first failure).
     */
    public static function delayForAttempt(int $attempt): int
    {
        $attempt = max(1, $attempt);
        $multiplier = 2 ** min($attempt - 1, 10);
        $delay = self::INITIAL_SECONDS * $multiplier;

        return min(self::MAX_SECONDS, $delay);
    }

    public static function nextRetryTimestamp(int $attempt, ?int $now = null): int
    {
        return ($now ?? time()) + self::delayForAttempt($attempt);
    }
}
