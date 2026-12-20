<?php

namespace App\Photo;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\DatePoint;

/**
 * Cherche dans le stockage les fichiers qui n'appartiennent à aucune photo.
 */
class OrphanFinder
{
    /** Un fichier de photo se nomme {uuid}.{extension}, pour l'original comme pour la miniature. */
    private const string PHOTO_FILE = '/^([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})\.(?:jpg|png|webp)$/';

    /** Préfixe des fichiers temporaires de PhotoStorage::write() (tempnam). */
    private const string TEMPORARY_PREFIX = '.tmp-';

    /** Nombre d'UUID interrogés d'un coup. */
    private const int CHUNK = 500;

    public function __construct(
        private readonly PhotoStorage $storage,
        private readonly Connection $connection,
    ) {
    }

    /**
     * Fichiers sans ligne photo, modifiés avant $olderThan. Les autres, ceux qu'on ne reconnaît pas aussi, sont laissés en paix.
     * Un fichier plus récent peut être en cours d'écriture : la ligne n'existe qu'à la fin de l'import.
     *
     * @return iterable<\SplFileInfo>
     */
    public function find(DatePoint $olderThan): iterable
    {
        $limit = $olderThan->getTimestamp();
        /** @var list<\SplFileInfo> $temporary */
        $temporary = [];
        /** @var array<string, list<\SplFileInfo>> $byId */
        $byId = [];

        foreach ($this->storage->files() as $file) {
            // Un fichier supprimé pendant le parcours (une photo effacée en même temps) n'est pas une raison d'arrêter le nettoyage.
            try {
                if (!$file->isFile() || $file->getMTime() >= $limit) {
                    continue;
                }
            } catch (\RuntimeException) {
                continue;
            }

            $name = $file->getFilename();
            if (str_starts_with($name, self::TEMPORARY_PREFIX)) {
                $temporary[] = $file;
            } elseif (1 === preg_match(self::PHOTO_FILE, $name, $matches)) {
                $byId[$matches[1]][] = $file;
            }
        }

        yield from $temporary;

        foreach (array_chunk(array_keys($byId), self::CHUNK) as $ids) {
            $existing = array_flip($this->connection->fetchFirstColumn(
                'SELECT id FROM photo WHERE id IN (?)',
                [$ids],
                [ArrayParameterType::STRING],
            ));

            foreach ($ids as $id) {
                if (!isset($existing[$id])) {
                    yield from $byId[$id];
                }
            }
        }
    }
}
