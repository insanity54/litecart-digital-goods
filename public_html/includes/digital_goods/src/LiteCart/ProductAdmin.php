<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods\LiteCart;

/**
 * Product-editor integration: save/delete a product's opt-in digital goods
 * configuration and render the Digital Goods tab in the Catalog product
 * editor.
 */
final class ProductAdmin
{
    public const TYPE_NONE = 0;

    /**
     * @param array<string, mixed>|null $upload A single $_FILES entry.
     */
    public static function save(int $productId, mixed $typeValue, ?array $upload = null): void
    {
        if ($productId <= 0) {
            throw new \RuntimeException('The product must be saved before configuring digital goods.');
        }

        $type = is_numeric($typeValue) ? (int) $typeValue : self::TYPE_NONE;

        if ($type === self::TYPE_NONE) {
            ProductRepository::deleteProduct($productId);
            return;
        }

        if (!in_array(
            $type,
            [
                ProductRepository::TYPE_DOWNLOADABLE,
                ProductRepository::TYPE_WEBHOOK,
                ProductRepository::TYPE_MANUAL,
            ],
            true
        )) {
            throw new \InvalidArgumentException('Invalid digital goods type.');
        }

        ProductRepository::saveProduct($productId, $type, $upload);
    }

    public static function delete(int $productId): void
    {
        if ($productId <= 0) {
            return;
        }

        ProductRepository::deleteProduct($productId);
    }

    /**
     * Renders the Digital Goods tab pane for the product editor form.
     */
    public static function renderTab(int $productId): string
    {
        $config = $productId > 0 ? ProductRepository::find($productId) : null;
        $postedType = isset($_POST['digital_goods_type']) && is_numeric($_POST['digital_goods_type'])
            ? (int) $_POST['digital_goods_type']
            : null;
        $selectedType = $postedType ?? ($config !== null ? (int) ($config['type'] ?? self::TYPE_NONE) : self::TYPE_NONE);
        $hasArchive = $config !== null && trim((string) ($config['archive_path'] ?? '')) !== '';
        $intact = $hasArchive && $config !== null ? ProductRepository::archiveIsIntact($config) : null;
        $moduleUrl = \document::link(\WS_DIR_ADMIN, [
            'app' => 'modules',
            'doc' => 'edit_order',
            'module_id' => 'om_digital_goods',
        ]);

        $types = [
            self::TYPE_NONE => (string) \language::translate('digital_goods:type_none', 'Not a digital product (physical)'),
            ProductRepository::TYPE_DOWNLOADABLE => AdminView::typeLabel(ProductRepository::TYPE_DOWNLOADABLE),
            ProductRepository::TYPE_WEBHOOK => AdminView::typeLabel(ProductRepository::TYPE_WEBHOOK),
            ProductRepository::TYPE_MANUAL => AdminView::typeLabel(ProductRepository::TYPE_MANUAL),
        ];

        $options = '';
        foreach ($types as $value => $label) {
            $options .= '<option value="' . $value . '"' . ($value === $selectedType ? ' selected' : '') . '>'
                . self::escape($label) . '</option>';
        }

        $html = '<div id="tab-digital-goods" class="tab-pane">'
            . '<h2>' . self::escape((string) \language::translate('digital_goods:title_digital_goods', 'Digital Goods')) . '</h2>'
            . '<p class="text-muted">'
            . self::escape((string) \language::translate(
                'digital_goods:text_product_editor_intro',
                'Digital goods are opt-in per product. Physical products stay on "Not a digital product (physical)". Type 1 downloads an uploaded archive; Type 2 sends the buyer personalization text to the configured webhook; Type 3 is manually redeemed by an admin. Only Type 1 uses an archive.'
            ))
            . '</p>'
            . '<div class="row" style="max-width: 960px;">'
            . '<div class="form-group col-md-6">'
            . '<label>' . self::escape((string) \language::translate('title_type', 'Type')) . '</label>'
            . '<select class="form-control" id="digital-goods-type" name="digital_goods_type">' . $options . '</select>'
            . '</div>'
            . '<div class="form-group col-md-6" id="digital-goods-archive-group">'
            . '<label>' . self::escape((string) \language::translate('digital_goods:title_archive', 'Archive (Type 1 only)')) . '</label>'
            . '<input class="form-control" type="file" name="digital_goods_archive" accept=".zip,.tar,.gz,.tgz,application/zip">'
            . '<div class="small text-muted">'
            . self::escape((string) \language::translate(
                'digital_goods:text_archive_help',
                'Allowed: .zip, .tar, .tar.gz, .tgz, .gz. Required for Type 1 downloadables. Leave blank to keep the current archive when saving.'
            ))
            . '</div>'
            . '</div>'
            . '</div>';

        if ($config !== null) {
            $html .= '<div class="table-responsive" style="max-width: 960px;">'
                . '<table class="table table-striped"><tbody>'
                . '<tr><th style="width: 30%;">' . self::escape((string) \language::translate('title_type', 'Type')) . '</th><td>'
                . self::escape(AdminView::typeLabel((int) ($config['type'] ?? self::TYPE_NONE)))
                . '</td></tr>';

            if ($hasArchive) {
                $html .= '<tr><th>' . self::escape((string) \language::translate('digital_goods:title_archive_file', 'Archive File')) . '</th><td>'
                    . self::escape((string) ($config['archive_filename'] ?? ''))
                    . ' (' . (int) ($config['archive_size'] ?? 0) . ' bytes) '
                    . ($intact === true
                        ? '<span class="badge bg-success">' . self::escape((string) \language::translate('digital_goods:integrity_ok', 'Integrity OK')) . '</span>'
                        : '<span class="badge bg-danger">' . self::escape((string) \language::translate('digital_goods:integrity_failed', 'Integrity FAILED')) . '</span>')
                    . '<div class="small text-muted"><code>' . self::escape((string) ($config['archive_sha256'] ?? '')) . '</code></div>'
                    . '</td></tr>';
            } else {
                $archiveMessage = $selectedType === ProductRepository::TYPE_DOWNLOADABLE
                    ? (string) \language::translate('digital_goods:text_no_archive', 'No archive uploaded')
                    : (string) \language::translate('digital_goods:text_archive_not_used', 'Archive is only used for Type 1 products.');
                $html .= '<tr><th>' . self::escape((string) \language::translate('digital_goods:title_archive_file', 'Archive File')) . '</th><td>'
                    . self::escape($archiveMessage)
                    . '</td></tr>';
            }

            $html .= '</tbody></table></div>';
        } else {
            $html .= '<p class="text-muted">'
                . self::escape((string) \language::translate(
                    'digital_goods:text_not_configured',
                    'This product is currently a physical product (no digital goods configuration).'
                ))
                . '</p>';
        }

        $html .= '<p class="small"><a href="' . self::escape($moduleUrl) . '">'
            . self::escape((string) \language::translate('digital_goods:text_webhook_settings_link', 'Webhook URL, auth token, code delivery, and cron key are configured in Modules > Order Modules > Digital Goods.'))
            . '</a></p>'
            . '<script>'
            . '(function(){'
            . 'var typeSelect=document.querySelector(\'select[name="digital_goods_type"]\');'
            . 'var archiveGroup=document.getElementById(\'digital-goods-archive-group\');'
            . 'if(!typeSelect||!archiveGroup)return;'
            . 'var archiveInput=archiveGroup.querySelector(\'input[type="file"]\');'
            . 'function toggleArchive(){'
            . 'var show=typeSelect.value==="1";'
            . 'archiveGroup.style.display=show?"":"none";'
            . 'if(archiveInput)archiveInput.disabled=!show;'
            . '}'
            . 'typeSelect.addEventListener("change",toggleArchive);'
            . 'toggleArchive();'
            . '})();'
            . '</script>'
            . '</div>';

        return $html;
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
