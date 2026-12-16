<?php

declare(strict_types=1);

if (!defined('FS_DIR_APP')) {
    return;
}

require_once FS_DIR_APP . 'includes/digital_goods/bootstrap.php';

use LiteCartDigitalGoods\LiteCart\CustomerLinks;
use LiteCartDigitalGoods\LiteCart\FulfillmentService;
use LiteCartDigitalGoods\LiteCart\OrderSnapshot;
use LiteCartDigitalGoods\LiteCart\ProductRepository;
use LiteCartDigitalGoods\LiteCart\Settings;
use LiteCartDigitalGoods\Logger;
use LiteCartDigitalGoods\Personalization;

#[AllowDynamicProperties]
class om_digital_goods
{
    public $id = __CLASS__;
    public $name = 'Digital Goods';
    public $description = 'Delivers downloadable files, webhook-personalized items, and manually redeemed digital goods.';
    public $author = 'insanity54';
    public $version = '1.0.0';
    public $website = 'https://github.com/insanity54/litecart-digital-goods';
    public $priority = 0;
    public $settings = [];
    public $status = 0;

    public function validate($order)
    {
        if (!Settings::isTruthy(($this->settings !== [] ? $this->settings : Settings::current())['status'] ?? '0')) {
            return false;
        }

        $orderData = is_array($order) ? $order : (array) ($order->data ?? []);
        $items = is_array($orderData['items'] ?? null) ? $orderData['items'] : [];

        foreach ($items as $item) {
            if (!is_array($item) || empty($item['product_id'])) {
                continue;
            }

            $product = ProductRepository::find((int) $item['product_id']);
            if ($product === null || (int) ($product['type'] ?? 0) !== ProductRepository::TYPE_WEBHOOK) {
                continue;
            }

            $options = OrderSnapshot::decodeOptions($item['options'] ?? []);
            if (Personalization::extract($options) !== '') {
                continue;
            }

            $message = (string) language::translate(
                'om_digital_goods:error_personalization_required',
                'Please provide the required personalization text for "%product".'
            );

            return [
                'error' => strtr($message, [
                    '%product' => (string) ($item['name'] ?? ''),
                ]),
            ];
        }

        return false;
    }

    public function after_process($order)
    {
        if (!Settings::isTruthy($this->settings['status'] ?? '0')) {
            return;
        }

        $orderData = is_array($order) ? $order : (array) ($order->data ?? []);

        try {
            (new FulfillmentService())->handleOrderAfterProcess($orderData);
        } catch (\Throwable $e) {
            Logger::error('Order after_process failed: ' . $e->getMessage(), [
                'order_id' => (int) ($orderData['id'] ?? 0),
            ]);
        }
    }

    public function success($order)
    {
        $orderData = is_array($order) ? $order : (array) ($order->data ?? []);
        $orderId = (int) ($orderData['id'] ?? 0);

        try {
            return CustomerLinks::renderOrderSuccess($orderId);
        } catch (\Throwable $e) {
            Logger::error('Could not render digital goods on the order confirmation page: ' . $e->getMessage(), [
                'order_id' => $orderId,
            ]);

            return '';
        }
    }

    public function update($order)
    {
        if (!Settings::isTruthy($this->settings['status'] ?? '0')) {
            return;
        }

        $orderData = is_array($order) ? $order : (array) ($order->data ?? []);

        try {
            (new FulfillmentService())->syncOrderUpdate($orderData);
        } catch (\Throwable $e) {
            Logger::error('Order update sync failed: ' . $e->getMessage(), [
                'order_id' => (int) ($orderData['id'] ?? 0),
            ]);
        }
    }

    public function delete($order)
    {
        $orderData = is_array($order) ? $order : (array) ($order->data ?? []);

        try {
            (new FulfillmentService())->deleteOrder((int) ($orderData['id'] ?? 0));
        } catch (\Throwable $e) {
            Logger::error('Order delete cleanup failed: ' . $e->getMessage(), [
                'order_id' => (int) ($orderData['id'] ?? 0),
            ]);
        }
    }

    public function install()
    {
        \LiteCartDigitalGoods\LiteCart\Schema::ensure();
    }

    public function uninstall()
    {
        // Keep stored entitlements and product archives so a reinstall does
        // not lose customer download links.
    }

    public function settings()
    {
        return [
            [
                'key' => 'status',
                'default_value' => '1',
                'title' => language::translate('om_digital_goods:title_status', 'Status'),
                'description' => language::translate('om_digital_goods:description_status', 'Enables or disables digital goods fulfillment.'),
                'function' => 'toggle("e/d")',
            ],
            [
                'key' => 'priority',
                'default_value' => '0',
                'title' => language::translate('om_digital_goods:title_priority', 'Priority'),
                'description' => language::translate('om_digital_goods:description_priority', 'Process this order module in the given priority order.'),
                'function' => 'number()',
            ],
            [
                'key' => 'webhook_url',
                'default_value' => '',
                'title' => language::translate('om_digital_goods:title_webhook_url', 'Webhook URL'),
                'description' => language::translate('om_digital_goods:description_webhook_url', 'URL that receives Type 2 personalization payloads (HTTP POST, must answer HTTP 201).'),
                'function' => 'text()',
                'placeholder' => 'https://example.com/webhook',
            ],
            [
                'key' => 'webhook_token',
                'default_value' => '',
                'title' => language::translate('om_digital_goods:title_webhook_token', 'Webhook Auth Token'),
                'description' => language::translate('om_digital_goods:description_webhook_token', 'Shared secret sent with each webhook request as a Bearer token and X-Webhook-Token header.'),
                'function' => 'text()',
            ],
            [
                'key' => 'deliver_code',
                'default_value' => '0',
                'title' => language::translate('om_digital_goods:title_deliver_code', 'Deliver Numeric Code'),
                'description' => language::translate('om_digital_goods:description_deliver_code', 'When enabled, a numeric code returned by the webhook (HTTP 201) is shown to the customer on the confirmation page, in emails, and in order history.'),
                'function' => 'toggle("e/d")',
            ],
            [
                'key' => 'cron_key',
                'default_value' => bin2hex(random_bytes(16)),
                'title' => language::translate('om_digital_goods:title_cron_key', 'Cron Key'),
                'description' => language::translate('om_digital_goods:description_cron_key', 'Secret key for the webhook retry cron URL (digital_goods/cron?key=...).'),
                'function' => 'text()',
            ],
        ];
    }
}
