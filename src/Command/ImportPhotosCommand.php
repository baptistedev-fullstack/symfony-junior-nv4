<?php

namespace App\Command;

use App\Entity\Album;
use App\Photo\PhotoImporter;
use App\Photo\PhotoRejected;
use App\Photo\Visibility;
use App\Repository\AlbumRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\File\InputFile;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:photos:import', description: 'Importe des photos dans un album, par le même chemin que le site')]
class ImportPhotosCommand
{
    private const string SLUG = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public function __construct(
        private readonly PhotoImporter $importer,
        private readonly AlbumRepository $albums,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument(description: 'Slug de l\'album')]
        string $album,
        #[Option(description: 'Crée l\'album s\'il n\'existe pas')]
        bool $create = false,
        #[Option(description: 'Visibilité de l\'album créé')]
        Visibility $visibility = Visibility::Public,
        #[Argument(description: 'Fichiers à importer')]
        InputFile ...$files,
    ): int {
        $target = $this->albums->findOneBy(['slug' => $album]);
        if (null === $target) {
            if (!$create) {
                $io->error(\sprintf('L\'album "%s" n\'existe pas. Ajoutez --create pour le créer.', $album));

                return Command::INVALID;
            }
            if (1 !== preg_match(self::SLUG, $album) || \strlen($album) > 140) {
                $io->error('Le slug d\'un album ne contient que des minuscules sans accent, des chiffres et des tirets.');

                return Command::INVALID;
            }

            $target = new Album(ucfirst(str_replace('-', ' ', $album)), $album, $visibility, DatePoint::createFromInterface($this->clock->now()));
            $this->entityManager->persist($target);
            $this->entityManager->flush();
        }

        $total = \count($files);
        $failed = false;
        // Un paramètre variadic peut recevoir des clés nommées : on numérote les fichiers dans l'ordre de la ligne de commande.
        foreach (array_values($files) as $index => $file) {
            $position = \sprintf('%d/%d', $index + 1, $total);
            // Ici le nom du fichier s'affiche : c'est le photographe qui vient de le taper.
            $name = OutputFormatter::escape($file->getFilename());

            try {
                $this->importer->import($target, $file);
                $io->writeln(\sprintf('[OK] %s : %s', $position, $name));
            } catch (PhotoRejected $rejected) {
                $failed = true;
                $io->writeln(\sprintf('[REFUSÉ] %s : %s (%s)', $position, OutputFormatter::escape($rejected->getMessage()), $name));
            } catch (\Throwable $exception) {
                // Rare : la base ou le disque a échoué. Un EntityManager fermé ne sert plus à personne : on s'arrête.
                $failed = true;
                $io->writeln(\sprintf('[ÉCHEC] %s : %s (%s)', $position, OutputFormatter::escape($exception->getMessage()), $name));
                if (!$this->entityManager->isOpen()) {
                    $io->error(\sprintf('La base de données n\'accepte plus d\'écriture : les %d fichiers suivants n\'ont pas été traités.', $total - $index - 1));

                    break;
                }
            }
        }

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
