<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods\LiteCart;

use LiteCartDigitalGoods\Logger;

/**
 * Sends the delivery/access email through LiteCart's email entity and marks
 * the included entitlements as notified.
 */
final class DeliveryService
{
    /**
     * @param array<string, mixed>|null $orderData
     */
    public function notifyOrder(int $orderId, ?array $orderData = null, bool $force = false): bool
    {
        if ($orderId <= 0) {
            return false;
        }

        $rows = EntitlementRepository::byOrder($orderId);
        $eligible = [];

        foreach ($rows as $row) {
            if ((string) ($row['status'] ?? '') !== EntitlementRepository::STATUS_FULFILLED) {
                continue;
            }

            if (!$force && !empty($row['notified_at'])) {
                continue;
            }

            $eligible[] = $row;
        }

        if ($eligible === []) {
            return false;
        }

        $order = $orderData !== null ? OrderSnapshot::fromArray($orderData) : OrderSnapshot::load($orderId);
        if ($order === null) {
            return false;
        }

        $recipient = trim((string) ($order['customer_email'] ?? ''));
        if ($recipient === '') {
            return false;
        }

        if (!\settings::get('email_status')) {
            Logger::error('Skipping digital goods delivery email because store email sending is disabled.', [
                'order_id' => $orderId,
            ]);

            return false;
        }

        $firstname = trim((string) ($order['customer_firstname'] ?? ''));
        $lastname = trim((string) ($order['customer_lastname'] ?? ''));
        $customerName = trim($firstname . ' ' . $lastname);
        $subject = strtr(
            \language::translate('digital_goods:email_subject', '[Order #%order_id] Your digital goods are ready'),
            ['%order_id' => (string) (int) $order['id']]
        );
        $body = $this->buildMessage($order, $eligible, $customerName);

        try {
            $email = new \ent_email();
            $email->add_recipient($recipient, $customerName)
                ->set_subject($subject)
                ->add_body($body);

            $sent = @$email->send();
            if (!$sent) {
                Logger::error('Failed to send digital goods delivery email.', [
                    'order_id' => $orderId,
                    'recipient' => $recipient,
                ]);

                return false;
            }

            EntitlementRepository::markNotified(
                array_map(static fn (array $row): int => (int) $row['id'], $eligible),
                date('Y-m-d H:i:s')
            );

            return true;
        } catch (\Throwable $e) {
            Logger::error('Failed to send digital goods delivery email: ' . $e->getMessage(), [
                'order_id' => $orderId,
                'recipient' => $recipient,
            ]);

            return false;
        }
    }

    /**
     * @param array<string, mixed> $order
     * @param array<int, array<string, mixed>> $rows
     */
    private function buildMessage(array $order, array $rows, string $customerName): string
    {
        $itemNames = $order['item_names'] ?? [];
        $deliverCode = Settings::deliverCodeEnabled();
        $lines = [];

        $lines[] = 'Hello' . ($customerName !== '' ? ' ' . $customerName : '') . ',';
        $lines[] = '';
        $lines[] = 'Your digital goods from order #' . (int) $order['id'] . ' are ready:';
        $lines[] = '';

        foreach ($rows as $row) {
            $orderItemId = (int) ($row['order_item_id'] ?? 0);
            $productId = (int) ($row['product_id'] ?? 0);
            $type = (int) ($row['type'] ?? ProductRepository::TYPE_DOWNLOADABLE);
            $name = isset($itemNames[$orderItemId]) && trim((string) $itemNames[$orderItemId]) !== ''
                ? (string) $itemNames[$orderItemId]
                : 'Digital item #' . $orderItemId;

            $lines[] = '- ' . $name;

            if ($type === ProductRepository::TYPE_WEBHOOK && trim((string) ($row['personalization'] ?? '')) !== '') {
                $lines[] = '  Personalization: ' . str_replace(["\r\n", "\r", "\n"], ' ', (string) $row['personalization']);
            }

            if ($type === ProductRepository::TYPE_WEBHOOK && $deliverCode && trim((string) ($row['code'] ?? '')) !== '') {
                $lines[] = '  Code: ' . trim((string) $row['code']);
            }

            $product = ProductRepository::find($productId);
            if ($product !== null && trim((string) ($product['archive_path'] ?? '')) !== '') {
                $url = CustomerLinks::downloadUrl($row);
                if ($url !== '') {
                    $lines[] = '  Download: ' . $url;
                }
            }

            if ($type === ProductRepository::TYPE_WEBHOOK && strlen(trim((string) ($row['code'] ?? ''))) === 0) {
                $lines[] = '  Your personalization has been processed.';
            }

            $lines[] = '';
        }

        if (!empty($order['public_key'])) {
            $lines[] = 'View your order: ' . \document::ilink('order', [
                'order_id' => (int) $order['id'],
                'public_key' => (string) $order['public_key'],
            ]);
            $lines[] = '';
        }

        $lines[] = 'Regards,';
        $storeName = trim((string) \settings::get('store_name'));
        if ($storeName !== '') {
            $lines[] = $storeName;
        }
        $lines[] = (string) \document::ilink('');

        return implode("\r\n", $lines);
    }
}
