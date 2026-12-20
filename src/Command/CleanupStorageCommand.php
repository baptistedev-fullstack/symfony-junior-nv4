<?php

namespace App\Command;

use App\Photo\OrphanFinder;
use App\Photo\PhotoStorage;
use App\Repository\PhotoRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Scheduler\Attribute\AsCronTask;

/**
 * Supprime les fichiers du stockage qui n'ont plus de photo : un envoi interrompu, une suppression bloquée.
 * Le Scheduler la lance chaque nuit en production, à 3 h 15 heure de Paris.
 */
#[AsCommand(name: 'app:storage:cleanup', description: 'Supprime les fichiers du stockage sans photo en base')]
#[AsCronTask('15 3 * * *', timezone: 'Europe/Paris', env: 'prod')]
class CleanupStorageCommand
{
    /** Un fichier plus récent peut être en cours d'écriture : on le laisse. */
    private const string GRACE_PERIOD = '-1 hour';

    public function __construct(
        private readonly OrphanFinder $orphans,
        private readonly PhotoRepository $photos,
        private readonly PhotoStorage $storage,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Compte les fichiers supprimables sans rien supprimer')]
        bool $dryRun = false,
    ): int {
        $olderThan = DatePoint::createFromInterface($this->clock->now())->modify(self::GRACE_PERIOD);

        $count = 0;
        $bytes = 0;
        $blocked = 0;
        foreach ($this->orphans->find($olderThan) as $file) {
            try {
                $size = (int) $file->getSize();
            } catch (\RuntimeException) {
                // Disparu entre la recherche et la suppression : il n'y a plus rien à nettoyer.
                continue;
            }

            if (!$dryRun && !@unlink($file->getPathname()) && is_file($file->getPathname())) {
                ++$blocked;

                continue;
            }

            ++$count;
            $bytes += $size;
        }

        $io->writeln(\sprintf(
            '%d %s %s (%d %s).',
            $count,
            $count > 1 ? 'fichiers' : 'fichier',
            $dryRun ? ($count > 1 ? 'supprimables' : 'supprimable') : ($count > 1 ? 'supprimés' : 'supprimé'),
            $bytes,
            $bytes > 1 ? 'octets' : 'octet',
        ));
        if ($blocked > 0) {
            $io->error(\sprintf('%d %s pas pu être supprimé%s.', $blocked, $blocked > 1 ? 'fichiers n\'ont' : 'fichier n\'a', $blocked > 1 ? 's' : ''));
        }

        $this->reportMissingOriginals($io);

        return $blocked > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * Une photo dont l'original a disparu est signalée, jamais supprimée : c'est au photographe de décider.
     */
    private function reportMissingOriginals(SymfonyStyle $io): void
    {
        $missing = 0;
        foreach ($this->photos->createQueryBuilder('p')->getQuery()->toIterable() as $position => $photo) {
            if (!is_file($this->storage->originalPath($photo))) {
                ++$missing;
                $io->warning(\sprintf('Photo %s : original manquant sur le disque.', $photo->getId()->toRfc4122()));
            }

            if (0 === ($position + 1) % 50) {
                $this->entityManager->clear();
            }
        }

        if ($missing > 0) {
            $io->writeln(\sprintf('%d %s sans original ; rien n\'a été supprimé en base.', $missing, $missing > 1 ? 'photos' : 'photo'));
        }
    }
}
