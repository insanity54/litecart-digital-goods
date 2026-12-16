<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods\LiteCart;

use LiteCartDigitalGoods\ArchiveVerifier;

/**
 * Stores the digital-goods configuration and archive for each product.
 *
 * Archives live under \FS_DIR_STORAGE . 'data/digital_goods/', which is
 * protected from direct HTTP access by LiteCart's data/.htaccess and a
 * dedicated .htaccess in the add-on directory.
 */
final class ProductRepository
{
    public const TYPE_DOWNLOADABLE = 1;
    public const TYPE_WEBHOOK = 2;
    public const TYPE_MANUAL = 3;

    /**
     * @return array<string, mixed>|null
     */
    public static function find(int $productId): ?array
    {
        if ($productId <= 0) {
            return null;
        }

        Schema::ensure();

        $query = \database::query(
            "SELECT * FROM " . \DB_TABLE_PREFIX . "digital_goods_products
             WHERE product_id = " . (int) $productId . "
             LIMIT 1;"
        );

        $row = \database::fetch($query);

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function all(): array
    {
        Schema::ensure();

        $rows = [];
        $query = \database::query(
            "SELECT * FROM " . \DB_TABLE_PREFIX . "digital_goods_products
             ORDER BY product_id;"
        );

        while ($row = \database::fetch($query)) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param array<string, mixed>|null $upload A single $_FILES entry.
     * @return array<string, mixed>
     */
    public static function saveProduct(int $productId, int $type, ?array $upload = null): array
    {
        if ($productId <= 0) {
            throw new \InvalidArgumentException('A product must be selected.');
        }

        if (!in_array($type, [self::TYPE_DOWNLOADABLE, self::TYPE_WEBHOOK, self::TYPE_MANUAL], true)) {
            throw new \InvalidArgumentException('Invalid digital goods type.');
        }

        $productQuery = \database::query(
            "SELECT id FROM " . \DB_TABLE_PREFIX . "products WHERE id = " . (int) $productId . " LIMIT 1;"
        );
        if (!\database::fetch($productQuery)) {
            throw new \RuntimeException('The selected product does not exist.');
        }

        Schema::ensure();

        $existing = self::find($productId);
        $archiveAllowed = $type === self::TYPE_DOWNLOADABLE;
        $hasUpload = $archiveAllowed
            && $upload !== null
            && isset($upload['error'])
            && (int) $upload['error'] !== UPLOAD_ERR_NO_FILE;
        $hasExistingArchive = $existing !== null && (string) ($existing['archive_path'] ?? '') !== '';

        if ($archiveAllowed && !$hasUpload && !$hasExistingArchive) {
            throw new \RuntimeException('Type 1 (downloadable) products require a downloadable archive.');
        }

        if ($archiveAllowed && !$hasUpload && $hasExistingArchive && $existing !== null && !self::archiveIsIntact($existing)) {
            throw new \RuntimeException('The existing archive failed its integrity check. Upload a fresh archive before saving.');
        }

        $now = date('Y-m-d H:i:s');
        $archiveData = null;

        if ($hasUpload && $upload !== null) {
            $archiveData = self::storeArchive($productId, $upload);
        }

        if ($existing === null) {
            $archivePath = $archiveData['path'] ?? '';
            $archiveFilename = $archiveData['filename'] ?? '';
            $archiveSha256 = $archiveData['sha256'] ?? '';
            $archiveSize = $archiveData['size'] ?? 0;

            \database::query(
                "INSERT INTO " . \DB_TABLE_PREFIX . "digital_goods_products
                (product_id, type, archive_path, archive_filename, archive_sha256, archive_size, date_updated, date_created)
                VALUES (
                    " . (int) $productId . ",
                    " . (int) $type . ",
                    '" . \database::input((string) $archivePath) . "',
                    '" . \database::input((string) $archiveFilename) . "',
                    '" . \database::input((string) $archiveSha256) . "',
                    " . (int) $archiveSize . ",
                    '" . $now . "',
                    '" . $now . "'
                );"
            );
        } else {
            $previousArchivePath = (string) ($existing['archive_path'] ?? '');

            if ($archiveAllowed) {
                $archivePath = $previousArchivePath;
                $archiveFilename = (string) ($existing['archive_filename'] ?? '');
                $archiveSha256 = (string) ($existing['archive_sha256'] ?? '');
                $archiveSize = (int) ($existing['archive_size'] ?? 0);

                if ($archiveData !== null) {
                    $archivePath = (string) $archiveData['path'];
                    $archiveFilename = (string) $archiveData['filename'];
                    $archiveSha256 = (string) $archiveData['sha256'];
                    $archiveSize = (int) $archiveData['size'];
                }
            } else {
                // Archives belong only to Type 1 products. Clear any archive
                // when a product is switched to Type 2 or Type 3.
                $archivePath = '';
                $archiveFilename = '';
                $archiveSha256 = '';
                $archiveSize = 0;
            }

            \database::query(
                "UPDATE " . \DB_TABLE_PREFIX . "digital_goods_products SET
                    type = " . (int) $type . ",
                    archive_path = '" . \database::input($archivePath) . "',
                    archive_filename = '" . \database::input($archiveFilename) . "',
                    archive_sha256 = '" . \database::input($archiveSha256) . "',
                    archive_size = " . (int) $archiveSize . ",
                    date_updated = '" . $now . "'
                WHERE product_id = " . (int) $productId . "
                LIMIT 1;"
            );

            if ($previousArchivePath !== '' && $previousArchivePath !== $archivePath) {
                self::deleteStoredFile($previousArchivePath);
            }
        }

        $row = self::find($productId);
        if ($row === null) {
            throw new \RuntimeException('Could not save the digital goods product configuration.');
        }

        return $row;
    }

    public static function deleteProduct(int $productId): void
    {
        Schema::ensure();

        $existing = self::find($productId);
        if ($existing === null) {
            return;
        }

        if ((string) ($existing['archive_path'] ?? '') !== '') {
            self::deleteStoredFile((string) $existing['archive_path']);
        }

        \database::query(
            "DELETE FROM " . \DB_TABLE_PREFIX . "digital_goods_products
             WHERE product_id = " . (int) $productId . "
             LIMIT 1;"
        );
    }

    public static function storageDir(): string
    {
        $dir = rtrim(\FS_DIR_STORAGE, '/\\') . '/data/digital_goods/';

        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Could not create the digital goods storage directory.');
        }

        $htaccess = $dir . '.htaccess';
        if (!is_file($htaccess)) {
            file_put_contents($htaccess, "<Files *>\n  Require all denied\n</Files>\n");
        }

        $index = $dir . 'index.html';
        if (!is_file($index)) {
            file_put_contents($index, '');
        }

        return $dir;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function archiveAbsolutePath(array $row): string
    {
        $relative = basename((string) ($row['archive_path'] ?? ''));
        if ($relative === '') {
            return '';
        }

        return self::storageDir() . $relative;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function archiveIsIntact(array $row): bool
    {
        $path = self::archiveAbsolutePath($row);
        if ($path === '' || !is_file($path)) {
            return false;
        }

        $expected = strtolower(trim((string) ($row['archive_sha256'] ?? '')));
        if ($expected === '') {
            return false;
        }

        try {
            $actual = strtolower(ArchiveVerifier::sha256($path));
        } catch (\Throwable $e) {
            return false;
        }

        return hash_equals($expected, $actual);
    }

    /**
     * @param array<string, mixed> $upload
     * @return array{path: string, filename: string, sha256: string, size: int}
     */
    private static function storeArchive(int $productId, array $upload): array
    {
        $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            throw new \RuntimeException(self::uploadErrorMessage($error));
        }

        $tmpName = (string) ($upload['tmp_name'] ?? '');
        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            throw new \RuntimeException('The uploaded archive could not be verified as an uploaded file.');
        }

        $originalFilename = ArchiveVerifier::sanitizeFilename((string) ($upload['name'] ?? 'archive.zip'));
        $verification = ArchiveVerifier::verify($tmpName, $originalFilename);

        if (!$verification['ok']) {
            throw new \RuntimeException('Archive integrity verification failed: ' . $verification['message']);
        }

        $sha256 = ArchiveVerifier::sha256($tmpName);
        $extension = $verification['extension'];
        $destinationName = 'product-' . $productId . '-' . substr($sha256, 0, 16) . '.' . $extension;
        $dir = self::storageDir();
        $destination = $dir . $destinationName;

        if (!move_uploaded_file($tmpName, $destination)) {
            throw new \RuntimeException('Could not store the uploaded archive.');
        }

        clearstatcache(true, $destination);
        $storedSha256 = ArchiveVerifier::sha256($destination);

        if (!hash_equals($sha256, $storedSha256)) {
            @unlink($destination);
            throw new \RuntimeException('Archive checksum mismatch after publishing; the file was removed.');
        }

        $verificationAfterPublish = ArchiveVerifier::verify($destination, $originalFilename);
        if (!$verificationAfterPublish['ok']) {
            @unlink($destination);
            throw new \RuntimeException('Archive verification failed after publishing: ' . $verificationAfterPublish['message']);
        }

        return [
            'path' => $destinationName,
            'filename' => $originalFilename,
            'sha256' => $storedSha256,
            'size' => (int) filesize($destination),
        ];
    }

    private static function deleteStoredFile(string $storedName): void
    {
        $name = basename($storedName);
        if ($name === '') {
            return;
        }

        $path = self::storageDir() . $name;
        if (is_file($path)) {
            @unlink($path);
        }
    }

    private static function uploadErrorMessage(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The uploaded archive is too large.',
            UPLOAD_ERR_PARTIAL => 'The archive was only partially uploaded.',
            UPLOAD_ERR_NO_FILE => 'No archive file was uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'Missing temporary upload directory.',
            UPLOAD_ERR_CANT_WRITE => 'Could not write the uploaded archive to disk.',
            UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the upload.',
            default => 'The archive upload failed (code ' . $code . ').',
        };
    }
}
