<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods\Tests\Support;

use LiteCartDigitalGoods\HttpResponse;
use LiteCartDigitalGoods\HttpTransport;
use RuntimeException;

final class FakeHttpTransport implements HttpTransport
{
    /** @var array<int, array{method: string, url: string, headers: array<string, string>, body: string, timeout: int}> */
    public array $requests = [];

    public function __construct(
        private ?HttpResponse $response = null,
        private ?RuntimeException $exception = null
    ) {
    }

    public function send(string $method, string $url, array $headers, string $body, int $timeout): HttpResponse
    {
        $this->requests[] = [
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'body' => $body,
            'timeout' => $timeout,
        ];

        if ($this->exception !== null) {
            throw $this->exception;
        }

        return $this->response ?? new HttpResponse(500, '');
    }
}
