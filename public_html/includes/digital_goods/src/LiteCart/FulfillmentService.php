<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods\LiteCart;

use LiteCartDigitalGoods\Backoff;
use LiteCartDigitalGoods\Logger;
use LiteCartDigitalGoods\Personalization;
use LiteCartDigitalGoods\WebhookClient;

/**
 * Coordinates entitlement creation, webhook delivery/retries, manual
 * redemption, and order updates.
 */
final class FulfillmentService
{
    private WebhookClient $webhookClient;

    public function __construct(?WebhookClient $webhookClient = null)
    {
        $this->webhookClient = $webhookClient ?? new WebhookClient();
    }

    /**
     * Called from the order module's after_process() once the order and its
     * items have been persisted at checkout.
     *
     * @param array<string, mixed> $orderData
     */
    public function handleOrderAfterProcess(array $orderData): void
    {
        Schema::ensure();

        $orderId = (int) ($orderData['id'] ?? 0);
        if ($orderId <= 0) {
            return;
        }

        $order = OrderSnapshot::fromArray($orderData);
        $items = $order['items'] ?? [];

        if (!is_array($items) || $items === []) {
            return;
        }

        foreach ($items as $item) {
            if (!is_array($item) || empty($item['product_id'])) {
                continue;
            }

            $orderItemId = (int) ($item['id'] ?? 0);
            if ($orderItemId <= 0) {
                continue;
            }

            if (EntitlementRepository::findByOrderItem($orderItemId) !== null) {
                continue;
            }

            $product = ProductRepository::find((int) $item['product_id']);
            if ($product === null) {
                continue;
            }

            $row = EntitlementRepository::createIfMissing($orderId, $item, $product);

            if ((int) $row['type'] === ProductRepository::TYPE_WEBHOOK) {
                $this->attemptWebhook($row, $order);
            }
        }

        (new DeliveryService())->notifyOrder($orderId, $order);
    }

    /**
     * Processes all due Type 2 webhook retries.
     *
     * @return array{processed: int, delivered: int, failed: int}
     */
    public function processDueWebhooks(int $limit = 25, ?int $now = null): array
    {
        Schema::ensure();

        $nowTimestamp = $now ?? time();
        $due = EntitlementRepository::dueWebhooks(date('Y-m-d H:i:s', $nowTimestamp), $limit);
        $orders = [];
        $notifyOrders = [];
        $processed = 0;
        $delivered = 0;
        $failed = 0;

        foreach ($due as $row) {
            $orderId = (int) ($row['order_id'] ?? 0);
            if (!isset($orders[$orderId])) {
                $orders[$orderId] = OrderSnapshot::load($orderId);
            }

            $order = $orders[$orderId];
            if ($order === null) {
                Logger::error('Skipping webhook retry because the order could not be loaded.', [
                    'entitlement_id' => (int) ($row['id'] ?? 0),
                    'order_id' => $orderId,
                ]);
                continue;
            }

            $processed++;
            if ($this->attemptWebhook($row, $order, $nowTimestamp)) {
                $delivered++;
                $notifyOrders[$orderId] = $order;
            } else {
                $failed++;
            }
        }

        $delivery = new DeliveryService();
        foreach ($notifyOrders as $orderId => $order) {
            $delivery->notifyOrder((int) $orderId, $order);
        }

        return [
            'processed' => $processed,
            'delivered' => $delivered,
            'failed' => $failed,
        ];
    }

    /**
     * Attempts a pending Type 2 webhook immediately from the admin screen.
     *
     * @return array{success: bool, error: string}
     */
    public function retryWebhookNow(int $entitlementId): array
    {
        $row = EntitlementRepository::find($entitlementId);
        if ($row === null) {
            return ['success' => false, 'error' => 'Digital goods item not found.'];
        }

        if ((int) ($row['type'] ?? 0) !== ProductRepository::TYPE_WEBHOOK) {
            return ['success' => false, 'error' => 'This item is not a webhook personalization item.'];
        }

        if ((string) ($row['status'] ?? '') === EntitlementRepository::STATUS_FULFILLED) {
            return ['success' => true, 'error' => ''];
        }

        $orderId = (int) ($row['order_id'] ?? 0);
        $order = OrderSnapshot::load($orderId);
        if ($order === null) {
            return ['success' => false, 'error' => 'Could not load order #' . $orderId . '.'];
        }

        if ($this->attemptWebhook($row, $order)) {
            (new DeliveryService())->notifyOrder($orderId, $order);

            return ['success' => true, 'error' => ''];
        }

        $updated = EntitlementRepository::find($entitlementId);

        return [
            'success' => false,
            'error' => (string) ($updated['last_error'] ?? 'Webhook delivery failed.'),
        ];
    }

    /**
     * Marks a Type 3 item complete and sends the customer their access email.
     *
     * @return array<string, mixed>
     */
    public function redeemManually(int $entitlementId): array
    {
        $row = EntitlementRepository::find($entitlementId);
        if ($row === null) {
            throw new \RuntimeException('Digital goods item not found.');
        }

        if ((int) ($row['type'] ?? 0) !== ProductRepository::TYPE_MANUAL) {
            throw new \RuntimeException('Only manually redeemed items can be marked complete.');
        }

        if ((string) ($row['status'] ?? '') === EntitlementRepository::STATUS_FULFILLED) {
            return $row;
        }

        EntitlementRepository::markFulfilled($entitlementId, null, date('Y-m-d H:i:s'));

        $updated = EntitlementRepository::find($entitlementId);
        if ($updated === null) {
            throw new \RuntimeException('Digital goods item could not be reloaded after redemption.');
        }

        $orderId = (int) ($updated['order_id'] ?? 0);
        $order = OrderSnapshot::load($orderId);
        if ($order !== null) {
            (new DeliveryService())->notifyOrder($orderId, $order);
        }

        return $updated;
    }

    /**
     * @param array<string, mixed> $orderData
     */
    public function syncOrderUpdate(array $orderData): void
    {
        $orderId = (int) ($orderData['id'] ?? 0);
        if ($orderId <= 0) {
            return;
        }

        $existing = EntitlementRepository::byOrder($orderId);
        if ($existing === []) {
            return;
        }

        $order = OrderSnapshot::fromArray($orderData);
        $items = is_array($order['items'] ?? null) ? $order['items'] : [];
        $currentOrderItemIds = [];
        $changed = false;

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $orderItemId = (int) ($item['id'] ?? 0);
            if ($orderItemId <= 0) {
                continue;
            }

            $currentOrderItemIds[] = $orderItemId;

            if (empty($item['product_id'])) {
                continue;
            }

            $product = ProductRepository::find((int) $item['product_id']);
            if ($product === null) {
                continue;
            }

            $row = EntitlementRepository::findByOrderItem($orderItemId);
            if ($row === null) {
                $row = EntitlementRepository::createIfMissing($orderId, $item, $product);
                if ((int) $row['type'] === ProductRepository::TYPE_WEBHOOK) {
                    $this->attemptWebhook($row, $order);
                }
                $changed = true;
                continue;
            }

            if ((string) ($row['status'] ?? '') === EntitlementRepository::STATUS_PENDING
                && (int) ($row['type'] ?? 0) === ProductRepository::TYPE_WEBHOOK
            ) {
                $personalization = Personalization::extract(
                    OrderSnapshot::decodeOptions($item['options'] ?? [])
                );

                if ($personalization !== '' && $personalization !== (string) ($row['personalization'] ?? '')) {
                    EntitlementRepository::updatePersonalization((int) $row['id'], $personalization);
                }
            }
        }

        foreach ($existing as $row) {
            $orderItemId = (int) ($row['order_item_id'] ?? 0);
            if (!in_array($orderItemId, $currentOrderItemIds, true)) {
                EntitlementRepository::delete((int) $row['id']);
                $changed = true;
            }
        }

        if ($changed) {
            (new DeliveryService())->notifyOrder($orderId, $order);
        }
    }

    public function deleteOrder(int $orderId): void
    {
        EntitlementRepository::deleteByOrder($orderId);
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, mixed> $order
     */
    private function attemptWebhook(array $row, array $order, ?int $now = null): bool
    {
        $nowTimestamp = $now ?? time();
        $url = (string) Settings::get('webhook_url', '');
        $token = (string) Settings::get('webhook_token', '');

        $result = $this->webhookClient->deliver($row, $order, $url, $token);

        if ($result->success) {
            EntitlementRepository::markFulfilled(
                (int) $row['id'],
                $result->code,
                date('Y-m-d H:i:s', $nowTimestamp)
            );

            return true;
        }

        $attempts = ((int) ($row['webhook_attempts'] ?? 0)) + 1;
        $nextRetryTimestamp = Backoff::nextRetryTimestamp($attempts, $nowTimestamp);
        $nowString = date('Y-m-d H:i:s', $nowTimestamp);
        $nextRetryString = date('Y-m-d H:i:s', $nextRetryTimestamp);
        $error = $result->error !== '' ? $result->error : 'Webhook delivery failed.';

        EntitlementRepository::markWebhookFailure(
            (int) $row['id'],
            $attempts,
            $error,
            $nextRetryString,
            $nowString
        );

        Logger::error('Webhook delivery failed.', [
            'entitlement_id' => (int) $row['id'],
            'order_id' => (int) ($row['order_id'] ?? 0),
            'order_item_id' => (int) ($row['order_item_id'] ?? 0),
            'attempt' => $attempts,
            'next_retry_at' => $nextRetryString,
            'error' => $error,
        ]);

        return false;
    }
}
