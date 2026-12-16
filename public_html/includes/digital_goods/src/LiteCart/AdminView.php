<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods\LiteCart;

/**
 * Shared admin UI fragments for the Digital Goods app and the order-edit
 * vMod panel.
 */
final class AdminView
{
    public static function actionUrl(): string
    {
        return \document::link(\WS_DIR_ADMIN, ['app' => 'digital_goods', 'doc' => 'orders']);
    }

    /**
     * @param array<string, mixed> $source
     */
    public static function redirectTarget(array $source): string
    {
        $fallback = self::actionUrl();
        $url = trim((string) ($source['return_url'] ?? ''));

        if ($url === '' || str_contains($url, "\n") || str_contains($url, "\r")) {
            return $fallback;
        }

        if (!str_starts_with($url, \WS_DIR_ADMIN) || str_starts_with($url, '//')) {
            return $fallback;
        }

        return $url;
    }

    public static function typeLabel(int $type): string
    {
        return match ($type) {
            ProductRepository::TYPE_DOWNLOADABLE => (string) \language::translate(
                'digital_goods:type_downloadable',
                'Type 1 - Downloadable file'
            ),
            ProductRepository::TYPE_WEBHOOK => (string) \language::translate(
                'digital_goods:type_webhook',
                'Type 2 - Webhook personalization'
            ),
            ProductRepository::TYPE_MANUAL => (string) \language::translate(
                'digital_goods:type_manual',
                'Type 3 - Manual redemption'
            ),
            default => 'Type ' . $type,
        };
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            EntitlementRepository::STATUS_FULFILLED => (string) \language::translate(
                'digital_goods:status_fulfilled',
                'Fulfilled'
            ),
            EntitlementRepository::STATUS_PENDING => (string) \language::translate(
                'digital_goods:status_pending',
                'Pending'
            ),
            default => $status,
        };
    }

    public static function statusBadge(string $status): string
    {
        $class = $status === EntitlementRepository::STATUS_FULFILLED ? 'bg-success' : 'bg-warning text-dark';

        return '<span class="badge ' . $class . '">'
            . self::escape(self::statusLabel($status))
            . '</span>';
    }

    /**
     * Action forms (Redeem / Retry / Resend) for one entitlement row.
     *
     * @param array<string, mixed> $row
     */
    public static function rowActions(array $row, string $returnUrl): string
    {
        $id = (int) ($row['id'] ?? 0);
        $type = (int) ($row['type'] ?? 0);
        $status = (string) ($row['status'] ?? '');
        if ($id <= 0) {
            return '';
        }

        $actionUrl = self::actionUrl();
        $html = '';

        if ($type === ProductRepository::TYPE_MANUAL && $status === EntitlementRepository::STATUS_PENDING) {
            $html .= self::actionForm(
                'dg_redeem_' . $id,
                $actionUrl,
                $id,
                'redeem',
                (string) \language::translate('digital_goods:button_redeem', 'Redeem'),
                'btn btn-success btn-sm',
                $returnUrl,
                (string) \language::translate('digital_goods:confirm_redeem', 'Mark this item as manually redeemed and send the customer their access email?')
            );
        }

        if ($type === ProductRepository::TYPE_WEBHOOK && $status === EntitlementRepository::STATUS_PENDING) {
            $html .= self::actionForm(
                'dg_retry_' . $id,
                $actionUrl,
                $id,
                'retry',
                (string) \language::translate('digital_goods:button_retry', 'Retry Now'),
                'btn btn-warning btn-sm',
                $returnUrl
            );
        }

        if ($status === EntitlementRepository::STATUS_FULFILLED) {
            $html .= self::actionForm(
                'dg_resend_' . $id,
                $actionUrl,
                $id,
                'resend',
                (string) \language::translate('digital_goods:button_resend_email', 'Resend Email'),
                'btn btn-default btn-sm',
                $returnUrl
            );
        }

        return $html;
    }

    /**
     * Digital Goods card injected into the LiteCart order editor.
     */
    public static function renderOrderPanel(int $orderId): string
    {
        if ($orderId <= 0) {
            return '';
        }

        $rows = EntitlementRepository::byOrder($orderId);
        if ($rows === []) {
            return '';
        }

        $order = OrderSnapshot::load($orderId);
        $names = is_array($order['item_names'] ?? null) ? $order['item_names'] : [];
        $returnUrl = \document::link(\WS_DIR_ADMIN, [
            'app' => 'orders',
            'doc' => 'edit_order',
            'order_id' => $orderId,
        ]);
        $deliverCode = Settings::deliverCodeEnabled();

        $body = '';
        foreach ($rows as $row) {
            $orderItemId = (int) ($row['order_item_id'] ?? 0);
            $name = isset($names[$orderItemId]) && trim((string) $names[$orderItemId]) !== ''
                ? (string) $names[$orderItemId]
                : 'Order item #' . $orderItemId;
            $type = (int) ($row['type'] ?? 0);
            $status = (string) ($row['status'] ?? '');
            $details = [];
            $details[] = self::escape(self::typeLabel($type));
            if ($type === ProductRepository::TYPE_WEBHOOK && trim((string) ($row['personalization'] ?? '')) !== '') {
                $details[] = (string) \language::translate('digital_goods:title_personalization', 'Personalization') . ': '
                    . nl2br(self::escape((string) $row['personalization']));
            }
            if ($type === ProductRepository::TYPE_WEBHOOK && $deliverCode && trim((string) ($row['code'] ?? '')) !== '') {
                $details[] = (string) \language::translate('digital_goods:title_code', 'Code') . ': <strong>'
                    . self::escape((string) $row['code']) . '</strong>';
            }
            if ((int) ($row['webhook_attempts'] ?? 0) > 0) {
                $attempts = (int) $row['webhook_attempts'];
                $detail = (string) \language::translate('digital_goods:title_attempts', 'Attempts') . ': ' . $attempts;
                if (!empty($row['next_retry_at'])) {
                    $detail .= ' (' . (string) \language::translate('digital_goods:title_next_retry', 'Next retry') . ': '
                        . self::escape((string) $row['next_retry_at']) . ')';
                }
                $details[] = $detail;
            }
            if (!empty($row['last_error'])) {
                $details[] = '<span class="text-danger">' . self::escape((string) $row['last_error']) . '</span>';
            }

            $body .= '<tr>'
                . '<td>' . self::escape($name) . '</td>'
                . '<td>' . self::statusBadge($status) . '</td>'
                . '<td>' . implode('<br>', $details) . '</td>'
                . '<td class="text-end">' . self::rowActions($row, $returnUrl) . '</td>'
                . '</tr>';
        }

        return '<div class="card card-app" id="box-digital-goods-order">'
            . '<div class="card-header"><div class="card-title">'
            . \functions::draw_fonticon('fa-download') . ' '
            . self::escape((string) \language::translate('digital_goods:title_digital_goods', 'Digital Goods'))
            . '</div></div>'
            . '<div class="card-body">'
            . '<table class="table table-striped table-hover data-table"><thead><tr>'
            . '<th>' . self::escape((string) \language::translate('title_item', 'Item')) . '</th>'
            . '<th>' . self::escape((string) \language::translate('title_status', 'Status')) . '</th>'
            . '<th>' . self::escape((string) \language::translate('title_details', 'Details')) . '</th>'
            . '<th></th>'
            . '</tr></thead><tbody>' . $body . '</tbody></table>'
            . '<p><a class="btn btn-default btn-sm" href="'
            . \functions::escape_html(\document::link(\WS_DIR_ADMIN, [
                'app' => 'digital_goods',
                'doc' => 'orders',
                'order_id' => $orderId,
            ]))
            . '">' . \functions::escape_html((string) \language::translate('digital_goods:title_open_app', 'Open Digital Goods')) . '</a></p>'
            . '</div></div>';
    }

    private static function actionForm(
        string $name,
        string $actionUrl,
        int $entitlementId,
        string $action,
        string $label,
        string $class,
        string $returnUrl,
        string $confirm = ''
    ): string {
        $confirmAttr = '';
        if ($confirm !== '') {
            $confirmAttr = ' onclick="return confirm(' . \functions::escape_attr(json_encode($confirm, JSON_HEX_APOS | JSON_HEX_QUOT)) . ');"';
        }

        return \functions::form_draw_form_begin($name, 'post', $actionUrl, false, 'style="display:inline-block; margin-inline-start: 4px;"')
            . '<input type="hidden" name="action" value="' . self::escape($action) . '">'
            . '<input type="hidden" name="entitlement_id" value="' . $entitlementId . '">'
            . '<input type="hidden" name="return_url" value="' . self::escape($returnUrl) . '">'
            . '<button class="' . self::escape($class) . '" type="submit"' . $confirmAttr . '>'
            . self::escape($label) . '</button>'
            . \functions::form_draw_form_end();
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
