<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods\LiteCart;

/**
 * Builds customer-facing download links, numeric codes, and order summaries.
 */
final class CustomerLinks
{
    /**
     * @param array<string, mixed> $row
     */
    public static function downloadUrl(array $row): string
    {
        $token = trim((string) ($row['download_token'] ?? ''));
        if ($token === '') {
            return '';
        }

        return \document::ilink('digital_goods/download', ['token' => $token]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function entriesForOrder(int $orderId): array
    {
        $rows = EntitlementRepository::byOrder($orderId);
        if ($rows === []) {
            return [];
        }

        $order = OrderSnapshot::load($orderId);
        $itemNames = $order['item_names'] ?? [];
        $deliverCode = Settings::deliverCodeEnabled();
        $entries = [];

        foreach ($rows as $row) {
            $orderItemId = (int) ($row['order_item_id'] ?? 0);
            $productId = (int) ($row['product_id'] ?? 0);
            $type = (int) ($row['type'] ?? ProductRepository::TYPE_DOWNLOADABLE);
            $accessible = (string) ($row['status'] ?? '') === EntitlementRepository::STATUS_FULFILLED;
            $product = ProductRepository::find($productId);
            $hasArchive = $product !== null && trim((string) ($product['archive_path'] ?? '')) !== '';

            $name = isset($itemNames[$orderItemId]) && trim((string) $itemNames[$orderItemId]) !== ''
                ? (string) $itemNames[$orderItemId]
                : 'Digital item #' . $orderItemId;

            $downloadUrl = $accessible && $hasArchive ? self::downloadUrl($row) : '';
            $code = $accessible && $type === ProductRepository::TYPE_WEBHOOK && $deliverCode
                ? trim((string) ($row['code'] ?? ''))
                : '';

            $entries[] = [
                'id' => (int) ($row['id'] ?? 0),
                'order_id' => (int) ($row['order_id'] ?? 0),
                'order_item_id' => $orderItemId,
                'product_id' => $productId,
                'name' => $name,
                'type' => $type,
                'status' => (string) ($row['status'] ?? EntitlementRepository::STATUS_PENDING),
                'accessible' => $accessible,
                'personalization' => (string) ($row['personalization'] ?? ''),
                'code' => $code,
                'download_url' => $downloadUrl,
                'download_filename' => $product !== null ? (string) ($product['archive_filename'] ?? '') : '',
            ];
        }

        return $entries;
    }

    /**
     * Buttons/codes rendered in the customer's order history row.
     */
    public static function renderOrderHistory(int $orderId): string
    {
        $entries = self::entriesForOrder($orderId);
        $parts = [];

        foreach ($entries as $entry) {
            if (empty($entry['accessible'])) {
                continue;
            }

            if ($entry['download_url'] !== '') {
                $parts[] = '<a class="btn btn-success btn-sm" style="margin-inline-start: 4px;" href="'
                    . self::escape((string) $entry['download_url']) . '" title="'
                    . self::escape((string) $entry['name']) . '">'
                    . self::escape(\language::translate('digital_goods:button_download', 'Download'))
                    . '</a>';
            }

            if ($entry['code'] !== '') {
                $parts[] = '<span class="digital-goods-code" style="display: inline-block; margin-inline-start: 4px;">'
                    . self::escape(\language::translate('digital_goods:title_code', 'Code')) . ': <strong>'
                    . self::escape((string) $entry['code']) . '</strong></span>';
            }
        }

        if ($parts === []) {
            return '';
        }

        return '<span class="digital-goods-access">' . implode(' ', $parts) . '</span>';
    }

    /**
     * Download/code block rendered on the printable order copy.
     */
    public static function renderPrintable(int $orderId): string
    {
        $entries = self::entriesForOrder($orderId);
        $items = [];

        foreach ($entries as $entry) {
            if (empty($entry['accessible'])) {
                continue;
            }

            $line = '<strong>' . self::escape((string) $entry['name']) . '</strong>';

            if ($entry['download_url'] !== '') {
                $line .= '<br><a href="' . self::escape((string) $entry['download_url']) . '">'
                    . self::escape(\language::translate('digital_goods:button_download', 'Download')) . '</a>';
            }

            if ($entry['code'] !== '') {
                $line .= '<br>' . self::escape(\language::translate('digital_goods:title_code', 'Code')) . ': <strong>'
                    . self::escape((string) $entry['code']) . '</strong>';
            }

            $items[] = '<li style="margin-bottom: 2mm;">' . $line . '</li>';
        }

        if ($items === []) {
            return '';
        }

        return '<div class="digital-goods-printable" style="margin: 4mm 0;">'
            . '<div class="label">' . self::escape(\language::translate('digital_goods:title_digital_downloads', 'Digital Downloads')) . '</div>'
            . '<ul class="list-unstyled">' . implode('', $items) . '</ul>'
            . '</div>';
    }

    /**
     * Card rendered on the order confirmation (success) page by the order module.
     */
    public static function renderOrderSuccess(int $orderId): string
    {
        $entries = self::entriesForOrder($orderId);
        if ($entries === []) {
            return '';
        }

        $items = [];

        foreach ($entries as $entry) {
            $name = self::escape((string) $entry['name']);
            $details = '';

            if (!empty($entry['accessible'])) {
                if ($entry['download_url'] !== '') {
                    $details .= '<a class="btn btn-success btn-sm" href="'
                        . self::escape((string) $entry['download_url']) . '">'
                        . self::escape(\language::translate('digital_goods:button_download', 'Download'))
                        . '</a>';
                }

                if ($entry['code'] !== '') {
                    $details .= ($details !== '' ? ' ' : '')
                        . '<span class="digital-goods-code">'
                        . self::escape(\language::translate('digital_goods:title_code', 'Code')) . ': <strong>'
                        . self::escape((string) $entry['code']) . '</strong></span>';
                }

                if ($details === '') {
                    $details = '<span class="badge bg-success">'
                        . self::escape(\language::translate('digital_goods:status_ready', 'Ready'))
                        . '</span>';
                }
            } elseif ((int) $entry['type'] === ProductRepository::TYPE_MANUAL) {
                $details = '<span class="badge bg-warning text-dark">'
                    . self::escape(\language::translate('digital_goods:status_awaiting_redemption', 'Awaiting manual redemption'))
                    . '</span>';
            } else {
                $details = '<span class="badge bg-secondary">'
                    . self::escape(\language::translate('digital_goods:status_processing', 'Processing'))
                    . '</span>';
            }

            $items[] = '<li style="margin-bottom: 12px;"><strong>' . $name . '</strong><br>' . $details . '</li>';
        }

        return '<div id="box-digital-goods" class="card">'
            . '<div class="card-header"><h2 class="card-title">'
            . self::escape(\language::translate('digital_goods:title_digital_goods', 'Digital Goods'))
            . '</h2></div>'
            . '<div class="card-body"><ul class="list-unstyled" style="margin-bottom: 0;">'
            . implode('', $items)
            . '</ul></div></div>';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
