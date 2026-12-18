<?php

namespace App\Photo;

use App\Entity\Photo;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Range les fichiers des photos hors de public/ :
 * originals/{deux derniers caractères}/{uuid}.{ext} et thumbnails/{taille}/{uuid}.webp.
 */
class PhotoStorage
{
    public function __construct(
        #[Autowire(param: 'app.storage_dir')]
        private readonly string $storageDir,
    ) {
    }

    public function originalPath(Photo $photo): string
    {
        $id = $photo->getId()->toRfc4122();

        // Les derniers caractères d'un UUID v7 sont aléatoires et répartissent les fichiers ; les premiers sont l'horodatage.
        return \sprintf('%s/originals/%s/%s.%s', $this->storageDir, substr($id, -2), $id, $photo->getFormat()->extension());
    }

    public function thumbnailPath(Photo $photo, ThumbnailSize $size): string
    {
        return \sprintf('%s/thumbnails/%s/%s.webp', $this->storageDir, $size->value, $photo->getId()->toRfc4122());
    }

    /**
     * Écrit d'abord un fichier temporaire du même dossier, puis le renomme : personne ne lit jamais un fichier à moitié écrit.
     */
    public function write(string $path, string $bytes): void
    {
        $dir = \dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0o775, true) && !is_dir($dir)) {
            throw new \RuntimeException(\sprintf('Impossible de créer le dossier "%s".', $dir));
        }

        $temporary = @tempnam($dir, '.tmp-');
        // tempnam() se rabat sur le dossier temporaire du système s'il ne peut pas écrire dans $dir : rename() changerait alors de disque.
        if (false === $temporary || \dirname($temporary) !== $dir) {
            throw new \RuntimeException(\sprintf('Impossible d\'écrire dans "%s".', $dir));
        }

        // tempnam() crée le fichier en 0600 : le serveur web doit pouvoir lire ce qu'écrit la commande.
        if (false === file_put_contents($temporary, $bytes) || !chmod($temporary, 0o644) || !rename($temporary, $path)) {
            @unlink($temporary);

            throw new \RuntimeException(\sprintf('Impossible d\'écrire "%s".', $path));
        }
    }

    /**
     * Supprime l'original et les miniatures ; un fichier déjà absent n'est pas une erreur.
     *
     * @throws \RuntimeException si un fichier présent n'a pas pu être supprimé
     */
    public function delete(Photo $photo): void
    {
        $paths = [$this->originalPath($photo)];
        foreach (ThumbnailSize::cases() as $size) {
            $paths[] = $this->thumbnailPath($photo, $size);
        }

        foreach ($paths as $path) {
            if (is_file($path) && !@unlink($path) && is_file($path)) {
                throw new \RuntimeException(\sprintf('Impossible de supprimer "%s".', $path));
            }
        }
    }

    /**
     * Tous les fichiers du stockage, fichiers temporaires compris.
     *
     * @return iterable<\SplFileInfo>
     */
    public function files(): iterable
    {
        if (!is_dir($this->storageDir)) {
            return;
        }

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->storageDir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            yield $file;
        }
    }
}
