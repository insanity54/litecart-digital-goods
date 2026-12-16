<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/digital_goods/bootstrap.php';

use LiteCartDigitalGoods\LiteCart\AdminView;
use LiteCartDigitalGoods\LiteCart\DeliveryService;
use LiteCartDigitalGoods\LiteCart\EntitlementRepository;
use LiteCartDigitalGoods\LiteCart\FulfillmentService;
use LiteCartDigitalGoods\LiteCart\ProductRepository;
use LiteCartDigitalGoods\LiteCart\Settings;

user::require_login();

document::$snippets['title'][] = language::translate('title_digital_goods_orders', 'Digital Goods Orders');
breadcrumbs::add(language::translate('title_digital_goods', 'Digital Goods'));
breadcrumbs::add(language::translate('title_digital_goods_orders', 'Orders'));

$service = new FulfillmentService();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $entitlementId = (int) ($_POST['entitlement_id'] ?? 0);
    $returnUrl = AdminView::redirectTarget($_POST);

    try {
        switch ($action) {
            case 'redeem':
                $service->redeemManually($entitlementId);
                notices::add('success', language::translate('success_digital_goods_redeemed', 'Item marked as redeemed. The customer can now access it.'));
                break;

            case 'retry':
                $result = $service->retryWebhookNow($entitlementId);
                if ($result['success']) {
                    notices::add('success', language::translate('success_digital_goods_webhook_delivered', 'Webhook delivered successfully.'));
                } else {
                    notices::add('errors', $result['error']);
                }
                break;

            case 'resend':
                $row = EntitlementRepository::find($entitlementId);
                if ($row === null) {
                    throw new \RuntimeException(language::translate('error_digital_goods_not_found', 'Digital goods item not found.'));
                }
                $orderId = (int) ($row['order_id'] ?? 0);
                $sent = (new DeliveryService())->notifyOrder($orderId, null, true);
                if ($sent) {
                    notices::add('success', language::translate('success_digital_goods_email_resent', 'Delivery email resent.'));
                } else {
                    notices::add('warnings', language::translate('warning_digital_goods_email_not_sent', 'The delivery email could not be sent. Check the order email address and email settings.'));
                }
                break;

            default:
                throw new \RuntimeException('Unknown action.');
        }
    } catch (\Throwable $e) {
        notices::add('errors', $e->getMessage());
    }

    header('Location: ' . $returnUrl);
    exit;
}

$filterOrderId = !empty($_GET['order_id']) ? (int) $_GET['order_id'] : null;
$rows = EntitlementRepository::allWithDetails($filterOrderId, 250);
$deliverCode = Settings::deliverCodeEnabled();
$selfUrl = document::link(WS_DIR_ADMIN, ['app' => 'digital_goods', 'doc' => 'orders']);
?>
<div class="card card-app">
  <div class="card-header">
    <div class="card-title">
      <?php echo $app_icon; ?> <?php echo language::translate('title_digital_goods_orders', 'Digital Goods Orders'); ?>
    </div>
    <div class="card-action">
      <a class="btn btn-default btn-sm" href="<?php echo functions::escape_html(document::link(WS_DIR_ADMIN, ['app' => 'digital_goods', 'doc' => 'settings'])); ?>">
        <?php echo functions::draw_fonticon('fa-cog'); ?> <?php echo language::translate('title_digital_goods_settings', 'Settings'); ?>
      </a>
    </div>
  </div>

  <div class="card-body">
    <?php if ($filterOrderId !== null) { ?>
    <p>
      <?php echo language::translate('text_digital_goods_filtered_order', 'Showing digital goods for order'); ?> #<?php echo $filterOrderId; ?>.
      <a href="<?php echo functions::escape_html($selfUrl); ?>"><?php echo language::translate('title_show_all', 'Show all'); ?></a>
    </p>
    <?php } ?>

    <?php if ($rows === []) { ?>
    <p><?php echo language::translate('text_digital_goods_no_items', 'No digital goods order items yet.'); ?></p>
    <?php } else { ?>
    <div class="table-responsive">
      <table class="table table-striped table-hover data-table">
        <thead>
          <tr>
            <th><?php echo language::translate('title_order', 'Order'); ?></th>
            <th><?php echo language::translate('title_item', 'Item'); ?></th>
            <th><?php echo language::translate('title_type', 'Type'); ?></th>
            <th><?php echo language::translate('title_status', 'Status'); ?></th>
            <th><?php echo language::translate('title_details', 'Details'); ?></th>
            <th><?php echo language::translate('title_downloads', 'Downloads'); ?></th>
            <th class="text-end"><?php echo language::translate('title_actions', 'Actions'); ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row) { ?>
          <?php
            $entitlementId = (int) $row['id'];
            $orderId = (int) $row['order_id'];
            $type = (int) $row['type'];
            $status = (string) $row['status'];
            $itemName = trim((string) ($row['item_name'] ?? ''));
            if ($itemName === '') {
              $itemName = 'Item #' . (int) ($row['order_item_id'] ?? 0);
            }
            $orderLink = document::link(WS_DIR_ADMIN, ['app' => 'orders', 'doc' => 'edit_order', 'order_id' => $orderId]);
          ?>
          <tr>
            <td>
              <a href="<?php echo functions::escape_html($orderLink); ?>">#<?php echo $orderId; ?></a>
              <?php if (!empty($row['order_reference'])) { ?>
              <div class="small text-muted"><?php echo functions::escape_html((string) $row['order_reference']); ?></div>
              <?php } ?>
              <?php if (!empty($row['order_customer_email'])) { ?>
              <div class="small text-muted"><?php echo functions::escape_html((string) $row['order_customer_email']); ?></div>
              <?php } ?>
            </td>
            <td>
              <?php echo functions::escape_html($itemName); ?>
              <?php if ((int) ($row['item_quantity'] ?? 1) > 1) { ?>
              &times;<?php echo (int) $row['item_quantity']; ?>
              <?php } ?>
              <div class="small text-muted"><?php echo !empty($row['order_date_created']) ? functions::escape_html((string) $row['order_date_created']) : ''; ?></div>
            </td>
            <td><?php echo functions::escape_html(AdminView::typeLabel($type)); ?></td>
            <td><?php echo AdminView::statusBadge($status); ?></td>
            <td>
              <?php if ($type === ProductRepository::TYPE_WEBHOOK && trim((string) ($row['personalization'] ?? '')) !== '') { ?>
              <div><strong><?php echo language::translate('title_personalization', 'Personalization'); ?>:</strong> <?php echo nl2br(functions::escape_html((string) $row['personalization'])); ?></div>
              <?php } ?>
              <?php if ($type === ProductRepository::TYPE_WEBHOOK && $deliverCode && trim((string) ($row['code'] ?? '')) !== '') { ?>
              <div><strong><?php echo language::translate('title_code', 'Code'); ?>:</strong> <code><?php echo functions::escape_html((string) $row['code']); ?></code></div>
              <?php } ?>
              <?php if ((int) ($row['webhook_attempts'] ?? 0) > 0) { ?>
              <div><?php echo language::translate('title_attempts', 'Attempts'); ?>: <?php echo (int) $row['webhook_attempts']; ?></div>
              <?php } ?>
              <?php if (!empty($row['next_retry_at'])) { ?>
              <div class="small"><?php echo language::translate('title_next_retry', 'Next retry'); ?>: <?php echo functions::escape_html((string) $row['next_retry_at']); ?></div>
              <?php } ?>
              <?php if (!empty($row['last_error'])) { ?>
              <div class="text-danger small"><?php echo functions::escape_html((string) $row['last_error']); ?></div>
              <?php } ?>
              <?php if (!empty($row['fulfilled_at'])) { ?>
              <div class="small"><?php echo language::translate('title_fulfilled_at', 'Fulfilled'); ?>: <?php echo functions::escape_html((string) $row['fulfilled_at']); ?></div>
              <?php } ?>
              <?php if (!empty($row['notified_at'])) { ?>
              <div class="small"><?php echo language::translate('title_notified_at', 'Email sent'); ?>: <?php echo functions::escape_html((string) $row['notified_at']); ?></div>
              <?php } ?>
            </td>
            <td>
              <?php echo (int) ($row['download_count'] ?? 0); ?>
              <?php if (!empty($row['last_download_at'])) { ?>
              <div class="small text-muted"><?php echo functions::escape_html((string) $row['last_download_at']); ?></div>
              <?php } ?>
            </td>
            <td class="text-end">
              <?php if ($type === ProductRepository::TYPE_MANUAL && $status === EntitlementRepository::STATUS_PENDING) { ?>
              <?php echo functions::form_draw_form_begin('dg_redeem_' . $entitlementId, 'post', false, false, 'style="display:inline-block;"'); ?>
                <input type="hidden" name="action" value="redeem">
                <input type="hidden" name="entitlement_id" value="<?php echo $entitlementId; ?>">
                <input type="hidden" name="return_url" value="<?php echo functions::escape_attr($selfUrl . ($filterOrderId !== null ? '&order_id=' . $filterOrderId : '')); ?>">
                <button class="btn btn-success btn-sm" type="submit" onclick="return confirm(<?php echo functions::escape_attr(json_encode(language::translate('text_digital_goods_confirm_redeem', 'Mark this item as manually redeemed and send the customer their access email?'))); ?>);">
                  <?php echo functions::draw_fonticon('fa-check'); ?> <?php echo language::translate('title_redeem', 'Redeem'); ?>
                </button>
              <?php echo functions::form_draw_form_end(); ?>
              <?php } ?>

              <?php if ($type === ProductRepository::TYPE_WEBHOOK && $status === EntitlementRepository::STATUS_PENDING) { ?>
              <?php echo functions::form_draw_form_begin('dg_retry_' . $entitlementId, 'post', false, false, 'style="display:inline-block;"'); ?>
                <input type="hidden" name="action" value="retry">
                <input type="hidden" name="entitlement_id" value="<?php echo $entitlementId; ?>">
                <input type="hidden" name="return_url" value="<?php echo functions::escape_attr($selfUrl . ($filterOrderId !== null ? '&order_id=' . $filterOrderId : '')); ?>">
                <button class="btn btn-warning btn-sm" type="submit">
                  <?php echo functions::draw_fonticon('fa-refresh'); ?> <?php echo language::translate('title_retry_now', 'Retry Now'); ?>
                </button>
              <?php echo functions::form_draw_form_end(); ?>
              <?php } ?>

              <?php if ($status === EntitlementRepository::STATUS_FULFILLED) { ?>
              <?php echo functions::form_draw_form_begin('dg_resend_' . $entitlementId, 'post', false, false, 'style="display:inline-block;"'); ?>
                <input type="hidden" name="action" value="resend">
                <input type="hidden" name="entitlement_id" value="<?php echo $entitlementId; ?>">
                <input type="hidden" name="return_url" value="<?php echo functions::escape_attr($selfUrl . ($filterOrderId !== null ? '&order_id=' . $filterOrderId : '')); ?>">
                <button class="btn btn-default btn-sm" type="submit">
                  <?php echo functions::draw_fonticon('fa-envelope'); ?> <?php echo language::translate('title_resend_email', 'Resend Email'); ?>
                </button>
              <?php echo functions::form_draw_form_end(); ?>
              <?php } ?>
            </td>
          </tr>
          <?php } ?>
        </tbody>
      </table>
    </div>
    <?php } ?>
  </div>
</div>
