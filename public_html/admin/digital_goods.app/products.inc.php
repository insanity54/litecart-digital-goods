<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/digital_goods/bootstrap.php';

use LiteCartDigitalGoods\LiteCart\AdminView;
use LiteCartDigitalGoods\LiteCart\ProductRepository;

user::require_login();

document::$snippets['title'][] = language::translate('title_digital_goods_products', 'Digital Goods Products');
breadcrumbs::add(language::translate('title_digital_goods', 'Digital Goods'));
breadcrumbs::add(language::translate('title_digital_goods_products', 'Products'));

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    $productId = (int) ($_POST['product_id'] ?? 0);

    try {
        if ($action === 'save') {
            $type = (int) ($_POST['type'] ?? 0);
            $upload = isset($_FILES['archive']) && is_array($_FILES['archive']) ? $_FILES['archive'] : null;

            ProductRepository::saveProduct($productId, $type, $upload);
            notices::add('success', language::translate('success_digital_goods_product_saved', 'Digital goods settings saved.'));

            header('Location: ' . AdminView::actionUrl());
            exit;
        }

        if ($action === 'delete') {
            ProductRepository::deleteProduct($productId);
            notices::add('success', language::translate('success_digital_goods_product_deleted', 'Digital goods settings removed.'));

            header('Location: ' . AdminView::actionUrl());
            exit;
        }
    } catch (\Throwable $e) {
        notices::add('errors', $e->getMessage());
    }
}

$languageCode = (string) (language::$selected['code'] ?? 'en');
$products = [];
$query = database::query(
    "SELECT p.id, p.code, p.sku, p.status, pi.name
     FROM " . DB_TABLE_PREFIX . "products p
     LEFT JOIN " . DB_TABLE_PREFIX . "products_info pi
       ON pi.product_id = p.id AND pi.language_code = '" . database::input($languageCode) . "'
     ORDER BY p.id DESC
     LIMIT 500;"
);

while ($row = database::fetch($query)) {
    if (is_array($row)) {
        $products[] = $row;
    }
}

$configs = [];
foreach (ProductRepository::all() as $config) {
    $configs[(int) $config['product_id']] = $config;
}

$typeOptions = [
    ProductRepository::TYPE_DOWNLOADABLE => AdminView::typeLabel(ProductRepository::TYPE_DOWNLOADABLE),
    ProductRepository::TYPE_WEBHOOK => AdminView::typeLabel(ProductRepository::TYPE_WEBHOOK),
    ProductRepository::TYPE_MANUAL => AdminView::typeLabel(ProductRepository::TYPE_MANUAL),
];
?>
<div class="card card-app">
  <div class="card-header">
    <div class="card-title">
      <?php echo $app_icon; ?> <?php echo language::translate('title_digital_goods_products', 'Digital Goods Products'); ?>
    </div>
    <div class="card-action">
      <a class="btn btn-default btn-sm" href="<?php echo functions::escape_html(document::link(WS_DIR_ADMIN, ['app' => 'modules', 'doc' => 'order'])); ?>">
        <?php echo functions::draw_fonticon('fa-cog'); ?> <?php echo language::translate('title_order_modules', 'Order Modules'); ?>
      </a>
    </div>
  </div>

  <div class="card-body">
    <p class="text-muted">
      <?php echo language::translate('text_digital_goods_products_intro', 'Choose a type for each product. Type 1 and Type 3 require an archive (.zip by default); Type 2 posts the buyer personalization text to the configured webhook. Archives are verified before publishing and before every download.'); ?>
    </p>

    <?php if ($products === []) { ?>
    <p><?php echo language::translate('text_digital_goods_no_products', 'No products found.'); ?></p>
    <?php } else { ?>
    <div class="table-responsive">
      <table class="table table-striped table-hover data-table">
        <thead>
          <tr>
            <th><?php echo language::translate('title_id', 'ID'); ?></th>
            <th class="main"><?php echo language::translate('title_product', 'Product'); ?></th>
            <th><?php echo language::translate('title_type', 'Type'); ?></th>
            <th><?php echo language::translate('title_archive', 'Archive'); ?></th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($products as $product) { ?>
          <?php
            $productId = (int) $product['id'];
            $config = $configs[$productId] ?? null;
            $selectedType = $config !== null ? (int) $config['type'] : ProductRepository::TYPE_DOWNLOADABLE;
            $hasArchive = $config !== null && trim((string) ($config['archive_path'] ?? '')) !== '';
            $intact = $hasArchive && $config !== null ? ProductRepository::archiveIsIntact($config) : null;
            $name = trim((string) ($product['name'] ?? ''));
            if ($name === '') {
              $name = 'Product #' . $productId;
            }
          ?>
          <tr>
            <td><?php echo $productId; ?></td>
            <td>
              <strong><?php echo functions::escape_html($name); ?></strong>
              <?php if (!empty($product['sku'])) { ?>
              <div class="small text-muted"><?php echo language::translate('title_sku', 'SKU'); ?>: <?php echo functions::escape_html((string) $product['sku']); ?></div>
              <?php } ?>
              <?php if ($config === null) { ?>
              <span class="badge bg-secondary"><?php echo functions::escape_html((string) language::translate('text_digital_goods_not_configured', 'Not configured')); ?></span>
              <?php } ?>
            </td>
            <td colspan="3">
              <?php echo functions::form_draw_form_begin('dg_product_' . $productId, 'post', false, true); ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="product_id" value="<?php echo $productId; ?>">
                <div class="row">
                  <div class="col-sm-4">
                    <select class="form-control" name="type" aria-label="<?php echo functions::escape_attr(language::translate('title_type', 'Type')); ?>">
                      <?php foreach ($typeOptions as $typeId => $label) { ?>
                      <option value="<?php echo $typeId; ?>"<?php echo $typeId === $selectedType ? ' selected' : ''; ?>><?php echo functions::escape_html($label); ?></option>
                      <?php } ?>
                    </select>
                  </div>
                  <div class="col-sm-4">
                    <input class="form-control" type="file" name="archive" accept=".zip,.tar,.gz,.tgz,application/zip">
                    <?php if ($config !== null) { ?>
                    <div class="small" style="margin-top: 4px;">
                      <?php if ($hasArchive) { ?>
                        <?php echo functions::escape_html((string) $config['archive_filename']); ?>
                        (<?php echo (int) $config['archive_size']; ?> bytes)
                        <?php if ($intact === true) { ?>
                        <span class="badge bg-success"><?php echo functions::escape_html((string) language::translate('text_digital_goods_integrity_ok', 'Integrity OK')); ?></span>
                        <?php } else { ?>
                        <span class="badge bg-danger"><?php echo functions::escape_html((string) language::translate('text_digital_goods_integrity_failed', 'Integrity FAILED')); ?></span>
                        <?php } ?>
                        <div class="text-muted"><code><?php echo functions::escape_html((string) $config['archive_sha256']); ?></code></div>
                      <?php } else { ?>
                        <?php echo functions::escape_html((string) language::translate('text_digital_goods_no_archive', 'No archive uploaded')); ?>
                      <?php } ?>
                    </div>
                    <?php } ?>
                  </div>
                  <div class="col-sm-4 text-end">
                    <button class="btn btn-success btn-sm" type="submit">
                      <?php echo functions::draw_fonticon('fa-save'); ?> <?php echo language::translate('title_save', 'Save'); ?>
                    </button>
                  </div>
                </div>
              <?php echo functions::form_draw_form_end(); ?>

              <?php if ($config !== null) { ?>
              <?php echo functions::form_draw_form_begin('dg_delete_' . $productId, 'post', false, false, 'style="display:inline-block; margin-top: 6px;"'); ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="product_id" value="<?php echo $productId; ?>">
                <button class="btn btn-danger btn-sm" type="submit" onclick="return confirm(<?php echo functions::escape_attr(json_encode(language::translate('text_digital_goods_confirm_delete', 'Remove digital goods settings and delete the stored archive?'))); ?>);">
                  <?php echo functions::draw_fonticon('fa-trash'); ?> <?php echo language::translate('title_delete', 'Delete'); ?>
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
