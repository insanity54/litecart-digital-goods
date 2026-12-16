<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods;

/**
 * Validates product archives before they are published (stored) and provides
 * filename sanitisation for downloads.
 */
final class ArchiveVerifier
{
    /** @var list<string> */
    private const ALLOWED_EXTENSIONS = ['zip', 'tar', 'gz', 'tgz', 'tar.gz'];

    /**
     * @return array{ok: bool, extension: string, message: string}
     */
    public static function verify(string $path, string $originalFilename): array
    {
        $extension = self::detectExtension($originalFilename);

        if ($extension === '') {
            return [
                'ok' => false,
                'extension' => '',
                'message' => 'Unsupported archive type. Allowed: .zip, .tar, .tar.gz, .tgz, .gz.',
            ];
        }

        if (!is_file($path) || !is_readable($path)) {
            return ['ok' => false, 'extension' => $extension, 'message' => 'Uploaded file is not readable.'];
        }

        $size = filesize($path);
        if ($size === false || $size <= 0) {
            return ['ok' => false, 'extension' => $extension, 'message' => 'Uploaded file is empty.'];
        }

        if ($extension === 'zip') {
            return self::verifyZip($path, $extension);
        }

        if ($extension === 'tar') {
            return self::verifyTar($path, $extension);
        }

        return self::verifyGzip($path, $extension);
    }

    public static function detectExtension(string $filename): string
    {
        $name = strtolower(basename(trim($filename)));

        if (str_ends_with($name, '.tar.gz')) {
            return 'tar.gz';
        }

        $extension = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));

        return in_array($extension, self::ALLOWED_EXTENSIONS, true) ? $extension : '';
    }

    public static function sha256(string $path): string
    {
        $hash = hash_file('sha256', $path);

        if ($hash === false) {
            throw new \RuntimeException('Could not calculate archive SHA-256 checksum.');
        }

        return $hash;
    }

    public static function sanitizeFilename(string $filename): string
    {
        $filename = basename(str_replace('\\', '/', trim($filename)));
        $filename = preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename) ?? '';
        $filename = trim($filename, '._');

        return $filename !== '' ? $filename : 'digital-goods-download';
    }

    /**
     * @return array{ok: bool, extension: string, message: string}
     */
    private static function verifyZip(string $path, string $extension): array
    {
        if (!class_exists(\ZipArchive::class)) {
            return ['ok' => false, 'extension' => $extension, 'message' => 'PHP zip extension is required to verify .zip archives.'];
        }

        $zip = new \ZipArchive();
        $result = $zip->open($path, \ZipArchive::CHECKCONS);

        if ($result !== true) {
            return ['ok' => false, 'extension' => $extension, 'message' => 'The ZIP archive is corrupt or could not be opened (code ' . (string) $result . ').'];
        }

        try {
            if ($zip->numFiles < 1) {
                return ['ok' => false, 'extension' => $extension, 'message' => 'The ZIP archive contains no files.'];
            }

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (!is_array($stat)) {
                    return ['ok' => false, 'extension' => $extension, 'message' => 'The ZIP archive contains an unreadable entry.'];
                }

                $name = (string) $stat['name'];
                if ($name === '') {
                    return ['ok' => false, 'extension' => $extension, 'message' => 'The ZIP archive contains an unnamed entry.'];
                }

                if (str_ends_with($name, '/')) {
                    continue; // directory entry
                }

                $stream = $zip->getStream($name);
                if ($stream === false) {
                    return ['ok' => false, 'extension' => $extension, 'message' => 'The ZIP entry "' . $name . '" could not be read.'];
                }

                $context = hash_init('crc32b');
                while (!feof($stream)) {
                    $chunk = fread($stream, 1048576);
                    if ($chunk === false) {
                        fclose($stream);
                        return ['ok' => false, 'extension' => $extension, 'message' => 'The ZIP entry "' . $name . '" could not be decompressed.'];
                    }
                    hash_update($context, $chunk);
                }
                fclose($stream);

                $actualCrc = strtolower(hash_final($context));
                $expectedCrc = strtolower(sprintf('%08x', $stat['crc'] & 0xFFFFFFFF));

                if ($actualCrc !== $expectedCrc) {
                    return ['ok' => false, 'extension' => $extension, 'message' => 'Checksum mismatch inside ZIP entry "' . $name . '".'];
                }
            }
        } finally {
            $zip->close();
        }

        return ['ok' => true, 'extension' => $extension, 'message' => ''];
    }

    /**
     * @return array{ok: bool, extension: string, message: string}
     */
    private static function verifyTar(string $path, string $extension): array
    {
        $size = filesize($path);
        if ($size === false || $size < 512 || ($size % 512) !== 0) {
            return ['ok' => false, 'extension' => $extension, 'message' => 'The TAR archive has an invalid size.'];
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return ['ok' => false, 'extension' => $extension, 'message' => 'The TAR archive could not be opened.'];
        }

        try {
            $header = fread($handle, 512);
            if (!is_string($header) || strlen($header) !== 512) {
                return ['ok' => false, 'extension' => $extension, 'message' => 'The TAR archive header could not be read.'];
            }

            $storedChecksum = trim(strtok(substr($header, 148, 8), "\0") ?: '');
            if ($storedChecksum === '' || !preg_match('/^[0-7]+$/', $storedChecksum)) {
                return ['ok' => false, 'extension' => $extension, 'message' => 'The TAR archive header checksum is missing.'];
            }

            $normalized = substr($header, 0, 148) . '        ' . substr($header, 156);
            $sum = 0;
            $length = strlen($normalized);
            for ($i = 0; $i < $length; $i++) {
                $sum += ord($normalized[$i]);
            }

            if ($sum !== (int) octdec($storedChecksum)) {
                return ['ok' => false, 'extension' => $extension, 'message' => 'The TAR archive header checksum does not match.'];
            }
        } finally {
            fclose($handle);
        }

        return ['ok' => true, 'extension' => $extension, 'message' => ''];
    }

    /**
     * @return array{ok: bool, extension: string, message: string}
     */
    private static function verifyGzip(string $path, string $extension): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            return ['ok' => false, 'extension' => $extension, 'message' => 'The GZIP archive could not be opened.'];
        }
        $magic = fread($handle, 2);
        fclose($handle);

        if ($magic !== "\x1f\x8b") {
            return ['ok' => false, 'extension' => $extension, 'message' => 'The file is not a valid GZIP archive.'];
        }

        $gz = gzopen($path, 'rb');
        if ($gz === false) {
            return ['ok' => false, 'extension' => $extension, 'message' => 'The GZIP archive could not be opened.'];
        }

        $tmpPath = '';
        $tmpHandle = null;
        $containsTar = in_array($extension, ['tgz', 'tar.gz'], true);

        if ($containsTar) {
            $tmpPath = tempnam(sys_get_temp_dir(), 'dg_tar_');
            if ($tmpPath === false) {
                gzclose($gz);
                return ['ok' => false, 'extension' => $extension, 'message' => 'Could not create a temporary file to verify the archive.'];
            }
            $tmpHandle = fopen($tmpPath, 'wb');
            if ($tmpHandle === false) {
                gzclose($gz);
                @unlink($tmpPath);
                return ['ok' => false, 'extension' => $extension, 'message' => 'Could not create a temporary file to verify the archive.'];
            }
        }

        $bytes = 0;
        try {
            while (!gzeof($gz)) {
                $chunk = gzread($gz, 1048576);
                if ($chunk === false) {
                    return ['ok' => false, 'extension' => $extension, 'message' => 'The GZIP archive could not be decompressed.'];
                }
                $bytes += strlen($chunk);
                if ($tmpHandle !== null) {
                    fwrite($tmpHandle, $chunk);
                }
            }
        } finally {
            gzclose($gz);
            if ($tmpHandle !== null) {
                fclose($tmpHandle);
            }
        }

        if ($bytes <= 0) {
            if ($tmpPath !== '') {
                @unlink($tmpPath);
            }
            return ['ok' => false, 'extension' => $extension, 'message' => 'The GZIP archive is empty.'];
        }

        if ($containsTar) {
            try {
                $tarResult = self::verifyTar($tmpPath, 'tar');
            } finally {
                @unlink($tmpPath);
            }

            if (!$tarResult['ok']) {
                return ['ok' => false, 'extension' => $extension, 'message' => 'The compressed TAR archive is corrupt: ' . $tarResult['message']];
            }
        }

        return ['ok' => true, 'extension' => $extension, 'message' => ''];
    }
}
