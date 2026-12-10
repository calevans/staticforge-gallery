<?php

declare(strict_types=1);

namespace Calevans\Gallery\Tests\Support;

trait TempDirTrait
{
    private string $tempDir = '';

    protected function createTempDir(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/gallery_test_' . bin2hex(random_bytes(8));
        mkdir($this->tempDir, 0755, true);
    }

    protected function removeTempDir(): void
    {
        if ($this->tempDir !== '') {
            $this->removeDirectory($this->tempDir);
            $this->tempDir = '';
        }
    }

    /**
     * @param list<string> $relativePaths
     */
    protected function touchFiles(array $relativePaths): void
    {
        foreach ($relativePaths as $relative) {
            $path = $this->tempDir . '/' . $relative;
            if (!is_dir(dirname($path))) {
                mkdir(dirname($path), 0755, true);
            }
            file_put_contents($path, 'x');
        }
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (array_diff(scandir($dir) ?: [], ['.', '..']) as $entry) {
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }
        rmdir($dir);
    }
}
