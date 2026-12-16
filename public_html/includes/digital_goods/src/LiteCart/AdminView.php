<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods\LiteCart;

/**
 * Shared admin UI fragments and order-editor actions for Digital Goods.
 */
final class AdminView
{
    /**
     * Handles the Redeem / Retry Now / Resend Email forms injected into the
     * LiteCart order editor, then redirects back to the same order.
     */
    public static function handleOrderAction(): void
    {
        $action = isset($_POST['dg_action']) ? (string) $_POST['dg_action'] : '';
        if ($action === '') {
            return;
        }

        $entitlementId = isset($_POST['dg_entitlement_id']) ? (int) $_POST['dg_entitlement_id'] : 0;
        $orderId = isset($_POST['dg_order_id']) ? (int) $_POST['dg_order_id'] : 0;

        try {
            switch ($action) {
                case 'redeem':
                    (new FulfillmentService())->redeemManually($entitlementId);
                    \notices::add('success', (string) \language::translate('success_digital_goods_redeemed', 'Item marked as redeemed. The customer can now access it.'));
                    break;

                case 'retry':
                    $result = (new FulfillmentService())->retryWebhookNow($entitlementId);
                    if ($result['success']) {
                        \notices::add('success', (string) \language::translate('success_digital_goods_webhook_delivered', 'Webhook delivered successfully.'));
                    } else {
                        \notices::add('errors', $result['error']);
                    }
                    break;

                case 'resend':
                    $row = EntitlementRepository::find($entitlementId);
                    if ($row === null) {
                        throw new \RuntimeException((string) \language::translate('error_digital_goods_not_found', 'Digital goods item not found.'));
                    }
                    if ($orderId <= 0) {
                        $orderId = (int) ($row['order_id'] ?? 0);
                    }
                    $sent = (new DeliveryService())->notifyOrder($orderId, null, true);
                    if ($sent) {
                        \notices::add('success', (string) \language::translate('success_digital_goods_email_resent', 'Delivery email resent.'));
                    } else {
                        \notices::add('warnings', (string) \language::translate('warning_digital_goods_email_not_sent', 'The delivery email could not be sent. Check the order email address and email settings.'));
                    }
                    break;

                default:
                    throw new \RuntimeException('Unknown action.');
            }
        } catch (\Throwable $e) {
            \notices::add('errors', $e->getMessage());
        }

        $params = $orderId > 0
            ? ['app' => 'orders', 'doc' => 'edit_order', 'order_id' => $orderId]
            : ['app' => 'orders', 'doc' => 'orders'];

        header('Location: ' . \document::link(\WS_DIR_ADMIN, $params));
        exit;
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
    public static function rowActions(array $row, string $actionUrl, int $orderId): string
    {
        $id = (int) ($row['id'] ?? 0);
        $type = (int) ($row['type'] ?? 0);
        $status = (string) ($row['status'] ?? '');
        if ($id <= 0) {
            return '';
        }

        $html = '';

        if ($type === ProductRepository::TYPE_MANUAL && $status === EntitlementRepository::STATUS_PENDING) {
            $html .= self::actionForm(
                'dg_redeem_' . $id,
                $actionUrl,
                $id,
                $orderId,
                'redeem',
                (string) \language::translate('digital_goods:button_redeem', 'Redeem'),
                'btn btn-success btn-sm',
                (string) \language::translate('digital_goods:confirm_redeem', 'Mark this item as manually redeemed and send the customer their access email?')
            );
        }

        if ($type === ProductRepository::TYPE_WEBHOOK && $status === EntitlementRepository::STATUS_PENDING) {
            $html .= self::actionForm(
                'dg_retry_' . $id,
                $actionUrl,
                $id,
                $orderId,
                'retry',
                (string) \language::translate('digital_goods:button_retry', 'Retry Now'),
                'btn btn-warning btn-sm'
            );
        }

        if ($status === EntitlementRepository::STATUS_FULFILLED) {
            $html .= self::actionForm(
                'dg_resend_' . $id,
                $actionUrl,
                $id,
                $orderId,
                'resend',
                (string) \language::translate('digital_goods:button_resend_email', 'Resend Email'),
                'btn btn-default btn-sm'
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
        $actionUrl = \document::link(\WS_DIR_ADMIN, [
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
                . '<td class="text-end">' . self::rowActions($row, $actionUrl, $orderId) . '</td>'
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
            . '</div></div>';
    }

    private static function actionForm(
        string $name,
        string $actionUrl,
        int $entitlementId,
        int $orderId,
        string $action,
        string $label,
        string $class,
        string $confirm = ''
    ): string {
        $confirmAttr = '';
        if ($confirm !== '') {
            $confirmAttr = ' onclick="return confirm(' . \functions::escape_attr(json_encode($confirm, JSON_HEX_APOS | JSON_HEX_QUOT)) . ');"';
        }

        return \functions::form_draw_form_begin($name, 'post', $actionUrl, false, 'style="display:inline-block; margin-inline-start: 4px;"')
            . '<input type="hidden" name="dg_action" value="' . self::escape($action) . '">'
            . '<input type="hidden" name="dg_entitlement_id" value="' . $entitlementId . '">'
            . '<input type="hidden" name="dg_order_id" value="' . $orderId . '">'
            . '<button class="' . self::escape($class) . '" type="submit"' . $confirmAttr . '>'
            . self::escape($label) . '</button>'
            . \functions::form_draw_form_end();
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
