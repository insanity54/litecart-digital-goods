<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods;

/**
 * Posts a buyer's personalization payload to the configured webhook.
 *
 * Success is HTTP 201. The optional numeric code is read from the response
 * body as JSON (common key names) or a plain numeric body.
 */
final class WebhookClient
{
    private const TIMEOUT_SECONDS = 15;
    private const MAX_ERROR_BODY_LENGTH = 500;

    /** @var list<string> */
    private const CODE_KEYS = [
        'code',
        'numeric_code',
        'number',
        'pin',
        'redeem_code',
        'voucher',
        'serial',
    ];

    private HttpTransport $transport;

    public function __construct(?HttpTransport $transport = null)
    {
        $this->transport = $transport ?? new CurlHttpTransport();
    }

    /**
     * @param array<string, mixed> $entitlement
     * @param array<string, mixed> $order
     * @return array<string, mixed>
     */
    public static function buildPayload(array $entitlement, array $order, ?int $timestamp = null): array
    {
        $firstname = trim((string) ($order['customer_firstname'] ?? ($order['customer']['firstname'] ?? '')));
        $lastname = trim((string) ($order['customer_lastname'] ?? ($order['customer']['lastname'] ?? '')));
        $email = trim((string) ($order['customer_email'] ?? ($order['customer']['email'] ?? '')));
        $itemName = (string) ($order['item_names'][(int) ($entitlement['order_item_id'] ?? 0)] ?? '');
        if ($itemName === '') {
            $itemName = (string) ($order['item_name'] ?? '');
        }

        return [
            'event' => 'digital_goods.personalization',
            'order_id' => (int) ($order['id'] ?? 0),
            'order_item_id' => (int) ($entitlement['order_item_id'] ?? 0),
            'order_reference' => (string) ($order['reference'] ?? ''),
            'product_id' => (int) ($entitlement['product_id'] ?? 0),
            'product_name' => $itemName,
            'personalization' => (string) ($entitlement['personalization'] ?? ''),
            'customer' => [
                'email' => $email,
                'name' => trim($firstname . ' ' . $lastname),
            ],
            'attempt' => ((int) ($entitlement['webhook_attempts'] ?? 0)) + 1,
            'timestamp' => gmdate('c', $timestamp ?? time()),
        ];
    }

    /**
     * @param array<string, mixed> $entitlement
     * @param array<string, mixed> $order
     */
    public function deliver(array $entitlement, array $order, string $webhookUrl, string $token): WebhookResult
    {
        $webhookUrl = trim($webhookUrl);
        if ($webhookUrl === '') {
            return new WebhookResult(false, null, '', 'Webhook URL is not configured.');
        }

        if (!preg_match('#^https?://#i', $webhookUrl)) {
            return new WebhookResult(false, null, '', 'Webhook URL must start with http:// or https://.');
        }

        $payload = self::buildPayload($entitlement, $order);
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        if ($json === false) {
            return new WebhookResult(false, null, '', 'Could not encode the webhook payload: ' . json_last_error_msg());
        }

        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'User-Agent' => 'LiteCart-DigitalGoods/1.0',
        ];

        $token = trim($token);
        if ($token !== '') {
            $headers['Authorization'] = 'Bearer ' . $token;
            $headers['X-Webhook-Token'] = $token;
            $headers['X-Digital-Goods-Token'] = $token;
        }

        try {
            $response = $this->transport->send('POST', $webhookUrl, $headers, $json, self::TIMEOUT_SECONDS);
        } catch (\Throwable $e) {
            return new WebhookResult(false, null, '', 'Webhook request failed: ' . $e->getMessage());
        }

        if ($response->statusCode === 201) {
            return new WebhookResult(true, 201, self::extractCode($response->body), '', $response->body);
        }

        if ($response->statusCode === null) {
            $message = $response->error !== '' ? $response->error : 'no response received';

            return new WebhookResult(false, null, '', 'Webhook request failed: ' . $message, $response->body);
        }

        $message = 'Webhook returned HTTP ' . $response->statusCode . ' (expected 201).';
        $excerpt = trim(preg_replace('/\s+/', ' ', $response->body) ?? '');
        if ($excerpt !== '') {
            $message .= ' Response: ' . substr($excerpt, 0, self::MAX_ERROR_BODY_LENGTH);
        }

        return new WebhookResult(false, $response->statusCode, '', $message, $response->body);
    }

    /**
     * Extracts a numeric code from a successful webhook response.
     */
    public static function extractCode(string $body): string
    {
        $trimmed = trim($body);
        if ($trimmed === '') {
            return '';
        }

        if (preg_match('/^\d+$/', $trimmed)) {
            return substr($trimmed, 0, 64);
        }

        $decoded = json_decode($trimmed, true);
        if (is_array($decoded)) {
            $found = self::findNumericCode($decoded, 0);
            if ($found !== '') {
                return substr($found, 0, 64);
            }
        }

        if (preg_match('/"(?:code|numeric_code|number|pin|redeem_code|voucher|serial)"\s*:\s*"?(\d+)"?/i', $trimmed, $matches)) {
            return substr($matches[1], 0, 64);
        }

        return '';
    }

    /**
     * @param array<mixed> $data
     */
    private static function findNumericCode(array $data, int $depth): string
    {
        if ($depth > 4) {
            return '';
        }

        foreach (self::CODE_KEYS as $wantedKey) {
            foreach ($data as $key => $value) {
                if (!is_string($key) || strtolower($key) !== $wantedKey) {
                    continue;
                }

                $code = self::normalizeNumericCode($value);
                if ($code !== '') {
                    return $code;
                }
            }
        }

        foreach ($data as $value) {
            if (is_array($value)) {
                $code = self::findNumericCode($value, $depth + 1);
                if ($code !== '') {
                    return $code;
                }
            }
        }

        return '';
    }

    private static function normalizeNumericCode(mixed $value): string
    {
        if (is_int($value)) {
            return $value >= 0 ? (string) $value : '';
        }

        if (is_string($value)) {
            $value = trim($value);

            return preg_match('/^\d+$/', $value) ? $value : '';
        }

        return '';
    }
}
