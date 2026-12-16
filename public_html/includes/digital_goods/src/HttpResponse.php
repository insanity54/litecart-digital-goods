<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods;

/**
 * Result of a webhook HTTP request.
 */
final class HttpResponse
{
    public function __construct(
        public readonly ?int $statusCode,
        public readonly string $body,
        public readonly string $error = ''
    ) {
    }
}
