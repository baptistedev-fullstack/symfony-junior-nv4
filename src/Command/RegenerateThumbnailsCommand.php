<?php

namespace App\Command;

use App\Photo\ImageProcessor;
use App\Photo\PhotoStorage;
use App\Photo\ThumbnailSize;
use App\Repository\AlbumRepository;
use App\Repository\PhotoRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:thumbnails:regenerate', description: 'Recrée les miniatures à partir des originaux')]
class RegenerateThumbnailsCommand
{
    /** Photos traitées avant de vider l'EntityManager : la mémoire reste stable sur une grande galerie. */
    private const int BATCH = 50;

    public function __construct(
        private readonly PhotoRepository $photos,
        private readonly AlbumRepository $albums,
        private readonly ImageProcessor $processor,
        private readonly PhotoStorage $storage,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param list<ThumbnailSize> $sizes
     */
    public function __invoke(
        SymfonyStyle $io,
        #[Option(name: 'size', description: 'Taille à recréer, répétable ; toutes par défaut')]
        array $sizes = [],
        #[Option(description: 'Limite aux photos de cet album (slug)')]
        ?string $album = null,
    ): int {
        if ([] === $sizes) {
            $sizes = ThumbnailSize::cases();
        }

        $query = $this->photos->createQueryBuilder('p')->orderBy('p.createdAt')->addOrderBy('p.id');
        if (null !== $album) {
            $found = $this->albums->findOneBy(['slug' => $album]);
            if (null === $found) {
                $io->error(\sprintf('L\'album "%s" n\'existe pas.', $album));

                return Command::INVALID;
            }
            $query->where('p.album = :album')->setParameter('album', $found);
        }

        $failures = 0;
        $done = 0;
        $progress = $io->createProgressBar((int) (clone $query)->select('COUNT(p.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult());
        $progress->start();

        foreach ($query->getQuery()->toIterable() as $photo) {
            $original = $this->storage->originalPath($photo);

            try {
                foreach ($sizes as $size) {
                    $this->storage->write($this->storage->thumbnailPath($photo, $size), $this->processor->thumbnail($original, $size));
                }
            } catch (\RuntimeException $exception) {
                ++$failures;
                $progress->clear();
                $io->writeln(\sprintf('[ÉCHEC] photo %s : %s', $photo->getId()->toRfc4122(), $exception->getMessage()));
                $progress->display();
            }

            $progress->advance();
            if (0 === ++$done % self::BATCH) {
                $this->entityManager->clear();
            }
        }

        $progress->finish();
        $io->newLine(2);

        if ($failures > 0) {
            $io->error(\sprintf('%d %s pas pu être recréée%s.', $failures, $failures > 1 ? 'photos n\'ont' : 'photo n\'a', $failures > 1 ? 's' : ''));

            return Command::FAILURE;
        }

        $io->success(\sprintf('%d %s traitée%s.', $done, $done > 1 ? 'photos' : 'photo', $done > 1 ? 's' : ''));

        return Command::SUCCESS;
    }
}
