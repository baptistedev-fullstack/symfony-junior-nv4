<?php

namespace App\Tests;

use Symfony\Component\Filesystem\Filesystem;

/**
 * Vide le stockage de test (var/storage_test) et contrôle son contenu ; à utiliser dans un KernelTestCase.
 */
trait StorageTrait
{
    private function resetStorage(): void
    {
        $storageDir = $this->storageDir();
        // Garde-fou : ne jamais vider le vrai stockage.
        $this->assertStringEndsWith('/var/storage_test', $storageDir);

        new Filesystem()->remove($storageDir);
    }

    private function assertStorageHasNoPhp(): void
    {
        foreach ($this->storedFiles() as $file) {
            $this->assertStringNotContainsString('<?php', (string) file_get_contents($file), $file.' contient du code PHP.');
        }
    }

    /**
     * @return list<string> Chemins des fichiers du stockage, triés
     */
    private function storedFiles(): array
    {
        $storageDir = $this->storageDir();
        if (!is_dir($storageDir)) {
            return [];
        }

        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($storageDir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[] = $file->getPathname();
        }
        sort($files);

        return $files;
    }

    private function storageDir(): string
    {
        $storageDir = static::getContainer()->getParameter('app.storage_dir');
        \assert(\is_string($storageDir));

        return $storageDir;
    }
}
