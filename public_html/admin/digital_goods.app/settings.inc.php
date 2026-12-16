<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/digital_goods/bootstrap.php';

use LiteCartDigitalGoods\LiteCart\Settings;

user::require_login();

document::$snippets['title'][] = language::translate('title_digital_goods_settings', 'Digital Goods Settings');
breadcrumbs::add(language::translate('title_digital_goods', 'Digital Goods'));
breadcrumbs::add(language::translate('title_digital_goods_settings', 'Settings'));

$settings = Settings::current(true);
$moduleSettingsUrl = document::link(WS_DIR_ADMIN, [
    'app' => 'modules',
    'doc' => 'edit_order',
    'module_id' => 'om_digital_goods',
]);
$jobSettingsUrl = document::link(WS_DIR_ADMIN, [
    'app' => 'modules',
    'doc' => 'edit_job',
    'module_id' => 'job_digital_goods',
]);
$webhookUrl = trim((string) ($settings['webhook_url'] ?? ''));
$cronKey = trim((string) ($settings['cron_key'] ?? ''));
$cronUrl = $cronKey !== '' ? document::ilink('digital_goods/cron', ['key' => $cronKey]) : '';
?>
<div class="card card-app">
  <div class="card-header">
    <div class="card-title">
      <?php echo $app_icon; ?> <?php echo language::translate('title_digital_goods_settings', 'Digital Goods Settings'); ?>
    </div>
  </div>

  <div class="card-body">
    <p class="text-muted">
      <?php echo language::translate('text_digital_goods_settings_intro', 'Webhook URL, token, code delivery, and the cron key live in the Digital Goods order module so checkout, the admin app, and the background job share one configuration.'); ?>
    </p>

    <table class="table">
      <tbody>
        <tr>
          <th style="width: 35%;"><?php echo language::translate('title_module_status', 'Module Status'); ?></th>
          <td>
            <?php if (Settings::isEnabled()) { ?>
            <span class="badge bg-success"><?php echo language::translate('text_enabled', 'Enabled'); ?></span>
            <?php } else { ?>
            <span class="badge bg-danger"><?php echo language::translate('text_disabled', 'Disabled'); ?></span>
            <?php } ?>
          </td>
        </tr>
        <tr>
          <th><?php echo language::translate('title_webhook_url', 'Webhook URL'); ?></th>
          <td>
            <?php if ($webhookUrl === '') { ?>
            <span class="text-danger"><?php echo language::translate('text_digital_goods_not_configured', 'Not configured'); ?></span>
            <?php } else { ?>
            <code><?php echo functions::escape_html($webhookUrl); ?></code>
            <?php } ?>
          </td>
        </tr>
        <tr>
          <th><?php echo language::translate('title_webhook_token', 'Webhook Auth Token'); ?></th>
          <td>
            <?php if (trim((string) ($settings['webhook_token'] ?? '')) === '') { ?>
            <span class="text-danger"><?php echo language::translate('text_digital_goods_not_configured', 'Not configured'); ?></span>
            <?php } else { ?>
            <span class="badge bg-success"><?php echo language::translate('text_digital_goods_configured', 'Configured'); ?></span>
            <?php } ?>
          </td>
        </tr>
        <tr>
          <th><?php echo language::translate('title_deliver_code', 'Deliver Numeric Code'); ?></th>
          <td><?php echo Settings::deliverCodeEnabled() ? language::translate('text_enabled', 'Enabled') : language::translate('text_disabled', 'Disabled'); ?></td>
        </tr>
        <tr>
          <th><?php echo language::translate('title_cron_url', 'Cron URL'); ?></th>
          <td>
            <?php if ($cronUrl === '') { ?>
            <span class="text-danger"><?php echo language::translate('text_digital_goods_cron_key_missing', 'Save the module settings once to generate a cron key.'); ?></span>
            <?php } else { ?>
            <input class="form-control" type="text" readonly value="<?php echo functions::escape_attr($cronUrl); ?>" onclick="this.select();">
            <div class="small text-muted">
              <?php echo language::translate('text_digital_goods_cron_hint', 'Call this URL every minute (or at least once per minute) from a cron job to process webhook retries between LiteCart job runs. The background job job_digital_goods also processes due retries.'); ?>
            </div>
            <?php } ?>
          </td>
        </tr>
      </tbody>
    </table>

    <p>
      <a class="btn btn-primary" href="<?php echo functions::escape_html($moduleSettingsUrl); ?>">
        <?php echo functions::draw_fonticon('fa-cog'); ?> <?php echo language::translate('title_edit_order_module', 'Edit order module settings'); ?>
      </a>
      <a class="btn btn-default" href="<?php echo functions::escape_html($jobSettingsUrl); ?>">
        <?php echo functions::draw_fonticon('fa-clock-o'); ?> <?php echo language::translate('title_edit_background_job', 'Edit background job settings'); ?>
      </a>
    </p>
  </div>
</div>
