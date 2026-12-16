<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods\Tests;

use LiteCartDigitalGoods\HttpResponse;
use LiteCartDigitalGoods\Tests\Support\FakeHttpTransport;
use LiteCartDigitalGoods\WebhookClient;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class WebhookClientTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $entitlement = [
        'id' => 7,
        'order_id' => 42,
        'order_item_id' => 99,
        'product_id' => 5,
        'personalization' => 'Happy birthday, Sam!',
        'webhook_attempts' => 1,
    ];

    /** @var array<string, mixed> */
    private array $order = [
        'id' => 42,
        'reference' => 'REF-42',
        'customer_email' => 'buyer@example.test',
        'customer_firstname' => 'Sam',
        'customer_lastname' => 'Buyer',
        'item_names' => [99 => 'Greeting Card'],
    ];

    public function testSuccessfulDeliverySendsExpectedJsonHeadersAndExtractsCode(): void
    {
        $transport = new FakeHttpTransport(new HttpResponse(201, '{"numeric_code":"482913"}'));
        $client = new WebhookClient($transport);

        $result = $client->deliver($this->entitlement, $this->order, 'https://hooks.example.test/digital', 'secret-token');

        self::assertTrue($result->success);
        self::assertSame(201, $result->statusCode);
        self::assertSame('482913', $result->code);
        self::assertCount(1, $transport->requests);

        $request = $transport->requests[0];
        self::assertSame('POST', $request['method']);
        self::assertSame('https://hooks.example.test/digital', $request['url']);
        self::assertSame('application/json', $request['headers']['Content-Type']);
        self::assertSame('Bearer secret-token', $request['headers']['Authorization']);
        self::assertSame('secret-token', $request['headers']['X-Webhook-Token']);
        self::assertSame('secret-token', $request['headers']['X-Digital-Goods-Token']);

        $payload = json_decode($request['body'], true);
        self::assertIsArray($payload);
        self::assertSame('digital_goods.personalization', $payload['event']);
        self::assertSame(42, $payload['order_id']);
        self::assertSame(99, $payload['order_item_id']);
        self::assertSame('Happy birthday, Sam!', $payload['personalization']);
        self::assertSame('buyer@example.test', $payload['customer']['email']);
        self::assertSame('Sam Buyer', $payload['customer']['name']);
        self::assertSame(2, $payload['attempt']);
    }

    public function testNon201ResponseIsAFailureWithDetails(): void
    {
        $transport = new FakeHttpTransport(new HttpResponse(200, 'OK but wrong status'));
        $client = new WebhookClient($transport);

        $result = $client->deliver($this->entitlement, $this->order, 'https://hooks.example.test/digital', '');

        self::assertFalse($result->success);
        self::assertSame(200, $result->statusCode);
        self::assertStringContainsString('HTTP 200', $result->error);
        self::assertStringContainsString('expected 201', $result->error);
    }

    public function testTransportExceptionBecomesFailure(): void
    {
        $transport = new FakeHttpTransport(null, new RuntimeException('connection refused'));
        $client = new WebhookClient($transport);

        $result = $client->deliver($this->entitlement, $this->order, 'https://hooks.example.test/digital', 'token');

        self::assertFalse($result->success);
        self::assertStringContainsString('connection refused', $result->error);
    }

    public function testMissingOrInvalidUrlDoesNotMakeARequest(): void
    {
        $transport = new FakeHttpTransport(new HttpResponse(201, ''));
        $client = new WebhookClient($transport);

        self::assertFalse($client->deliver($this->entitlement, $this->order, '', 'token')->success);
        self::assertFalse($client->deliver($this->entitlement, $this->order, 'ftp://example.test', 'token')->success);
        self::assertSame([], $transport->requests);
    }

    public function testExtractsCodesFromSupportedResponseShapes(): void
    {
        self::assertSame('123456', WebhookClient::extractCode('123456'));
        self::assertSame('42', WebhookClient::extractCode('{"code":42}'));
        self::assertSame('7788', WebhookClient::extractCode('{"data":{"redeem_code":"7788"}}'));
        self::assertSame('9001', WebhookClient::extractCode('{"result":{"pin":9001}}'));
        self::assertSame('', WebhookClient::extractCode('{"code":"ABC"}'));
        self::assertSame('', WebhookClient::extractCode(''));
        self::assertSame('', WebhookClient::extractCode('accepted'));
    }
}
