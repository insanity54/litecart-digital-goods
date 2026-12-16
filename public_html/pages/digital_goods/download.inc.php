<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/digital_goods/bootstrap.php';

use LiteCartDigitalGoods\ArchiveVerifier;
use LiteCartDigitalGoods\LiteCart\EntitlementRepository;
use LiteCartDigitalGoods\LiteCart\ProductRepository;
use LiteCartDigitalGoods\Logger;

$fail = static function (int $status, string $message): void {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo $message;
    exit;
};

$token = isset($_GET['token']) ? (string) $_GET['token'] : '';
$entitlement = EntitlementRepository::findByToken($token);

if ($entitlement === null) {
    $fail(404, (string) language::translate('digital_goods:error_invalid_download_link', 'This download link is not valid.'));
}

if ((string) ($entitlement['status'] ?? '') !== EntitlementRepository::STATUS_FULFILLED) {
    $fail(403, (string) language::translate('digital_goods:error_download_not_ready', 'This digital item is not ready to download yet.'));
}

$product = ProductRepository::find((int) ($entitlement['product_id'] ?? 0));
if ($product === null || trim((string) ($product['archive_path'] ?? '')) === '') {
    Logger::error('Download requested but the product has no archive configured.', [
        'entitlement_id' => (int) ($entitlement['id'] ?? 0),
        'product_id' => (int) ($entitlement['product_id'] ?? 0),
    ]);
    $fail(404, (string) language::translate('digital_goods:error_download_unavailable', 'This download is unavailable. Please contact the store.'));
}

if (!ProductRepository::archiveIsIntact($product)) {
    Logger::error('Download blocked because the archive failed its integrity check.', [
        'entitlement_id' => (int) ($entitlement['id'] ?? 0),
        'product_id' => (int) ($product['product_id'] ?? 0),
    ]);
    $fail(500, (string) language::translate('digital_goods:error_download_integrity', 'This download is temporarily unavailable because the file failed its integrity check.'));
}

$path = ProductRepository::archiveAbsolutePath($product);
if ($path === '' || !is_file($path) || !is_readable($path)) {
    Logger::error('Download blocked because the archive file is missing or unreadable.', [
        'entitlement_id' => (int) ($entitlement['id'] ?? 0),
        'product_id' => (int) ($product['product_id'] ?? 0),
    ]);
    $fail(500, (string) language::translate('digital_goods:error_download_unavailable', 'This download is unavailable. Please contact the store.'));
}

try {
    EntitlementRepository::recordDownload((int) ($entitlement['id'] ?? 0));
} catch (\Throwable $e) {
    Logger::error('Could not record a digital goods download: ' . $e->getMessage(), [
        'entitlement_id' => (int) ($entitlement['id'] ?? 0),
    ]);
}

if (method_exists('session', 'close')) {
    session::close();
}

while (ob_get_level() > 0) {
    ob_end_clean();
}

$filename = ArchiveVerifier::sanitizeFilename((string) ($product['archive_filename'] ?? 'download'));
if ($filename === '') {
    $filename = 'download';
}

$extension = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));
$mimeType = match ($extension) {
    'zip' => 'application/zip',
    'tar' => 'application/x-tar',
    'gz' => 'application/gzip',
    default => 'application/octet-stream',
};

$size = filesize($path);

header('Content-Type: ' . $mimeType);
header('Content-Disposition: attachment; filename="' . $filename . '"');
if ($size !== false) {
    header('Content-Length: ' . $size);
}
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Robots-Tag: noindex');

readfile($path);
exit;
