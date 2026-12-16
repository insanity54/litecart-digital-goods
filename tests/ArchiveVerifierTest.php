<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods\Tests;

use LiteCartDigitalGoods\ArchiveVerifier;
use PHPUnit\Framework\TestCase;

final class ArchiveVerifierTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/dg_test_' . bin2hex(random_bytes(6));
        mkdir($this->tmpDir, 0777, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tmpDir)) {
            $files = glob($this->tmpDir . '/*') ?: [];
            foreach ($files as $file) {
                @unlink($file);
            }
            @rmdir($this->tmpDir);
        }
    }

    public function testAcceptsAValidZipArchive(): void
    {
        $path = $this->makeZip('hello.txt', 'Hello digital goods');

        $result = ArchiveVerifier::verify($path, 'Product Files.zip');

        self::assertTrue($result['ok'], $result['message']);
        self::assertSame('zip', $result['extension']);
        self::assertSame(64, strlen(ArchiveVerifier::sha256($path)));
    }

    public function testRejectsCorruptZipArchive(): void
    {
        $path = $this->tmpDir . '/broken.zip';
        file_put_contents($path, "not a zip file");

        $result = ArchiveVerifier::verify($path, 'broken.zip');

        self::assertFalse($result['ok']);
        self::assertNotSame('', $result['message']);
    }

    public function testRejectsEmptyFileAndUnsupportedExtension(): void
    {
        $empty = $this->tmpDir . '/empty.zip';
        file_put_contents($empty, '');

        self::assertFalse(ArchiveVerifier::verify($empty, 'empty.zip')['ok']);
        self::assertFalse(ArchiveVerifier::verify($empty, 'notes.txt')['ok']);
        self::assertSame('', ArchiveVerifier::detectExtension('notes.txt'));
    }

    public function testDetectsArchiveExtensions(): void
    {
        self::assertSame('zip', ArchiveVerifier::detectExtension('files.ZIP'));
        self::assertSame('tar', ArchiveVerifier::detectExtension('files.tar'));
        self::assertSame('tar.gz', ArchiveVerifier::detectExtension('files.TAR.GZ'));
        self::assertSame('tgz', ArchiveVerifier::detectExtension('files.tgz'));
        self::assertSame('gz', ArchiveVerifier::detectExtension('files.gz'));
    }

    public function testSanitizesDownloadFilenames(): void
    {
        self::assertSame('evil_name.zip', ArchiveVerifier::sanitizeFilename('../../evil name.zip'));
        self::assertSame('archive.zip', ArchiveVerifier::sanitizeFilename('C:\\temp\\archive.zip'));
        self::assertSame('digital-goods-download', ArchiveVerifier::sanitizeFilename('...'));
        self::assertSame('digital-goods-download', ArchiveVerifier::sanitizeFilename(''));
    }

    public function testAcceptsValidGzipFile(): void
    {
        $path = $this->tmpDir . '/data.gz';
        $data = gzencode('compressed payload', 9);
        self::assertIsString($data);
        file_put_contents($path, $data);

        $result = ArchiveVerifier::verify($path, 'data.gz');

        self::assertTrue($result['ok'], $result['message']);
        self::assertSame('gz', $result['extension']);
    }

    private function makeZip(string $entryName, string $contents): string
    {
        $path = $this->tmpDir . '/archive.zip';
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
        $zip->addFromString($entryName, $contents);
        $zip->close();

        return $path;
    }
}
