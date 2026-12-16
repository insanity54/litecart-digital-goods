<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods\Tests;

use LiteCartDigitalGoods\Backoff;
use PHPUnit\Framework\TestCase;

final class BackoffTest extends TestCase
{
    public function testDelayGrowsIncrementallyAndCapsAtOneMinute(): void
    {
        self::assertSame(5, Backoff::delayForAttempt(1));
        self::assertSame(10, Backoff::delayForAttempt(2));
        self::assertSame(20, Backoff::delayForAttempt(3));
        self::assertSame(40, Backoff::delayForAttempt(4));
        self::assertSame(60, Backoff::delayForAttempt(5));
        self::assertSame(60, Backoff::delayForAttempt(6));
        self::assertSame(60, Backoff::delayForAttempt(100));
    }

    public function testAttemptsBelowOneUseTheInitialDelay(): void
    {
        self::assertSame(5, Backoff::delayForAttempt(0));
        self::assertSame(5, Backoff::delayForAttempt(-3));
    }

    public function testNextRetryTimestampUsesSuppliedClock(): void
    {
        self::assertSame(1005, Backoff::nextRetryTimestamp(1, 1000));
        self::assertSame(1060, Backoff::nextRetryTimestamp(20, 1000));
    }
}
