<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods;

final class WebhookResult
{
    public function __construct(
        public readonly bool $success,
        public readonly ?int $statusCode,
        public readonly string $code,
        public readonly string $error,
        public readonly string $responseBody = ''
    ) {
    }
}
