<?php

namespace App\Repository;

use App\Entity\Album;
use App\Entity\Photo;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\DatePointType;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * Les photos d'un album sont rangées par date d'envoi. La date est à la seconde près :
 * l'UUID v7, qui suit l'ordre de création, départage les photos de la même seconde.
 *
 * @extends ServiceEntityRepository<Photo>
 */
class PhotoRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Photo::class);
    }

    /**
     * @return list<Photo>
     */
    public function findInAlbum(Album $album): array
    {
        return $this->findBy(['album' => $album], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    public function findFirstInAlbum(Album $album): ?Photo
    {
        return $this->findOneBy(['album' => $album], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    /**
     * Place de la photo dans son album, à partir de 1 : elle sert au texte alternatif d'une photo sans légende.
     */
    public function position(Photo $photo): int
    {
        $before = $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.album = :album')
            ->andWhere('p.createdAt < :createdAt OR (p.createdAt = :createdAt AND p.id < :id)')
            ->setParameter('album', $photo->getAlbum())
            ->setParameter('createdAt', $photo->getCreatedAt(), DatePointType::NAME)
            ->setParameter('id', $photo->getId(), UuidType::NAME)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $before + 1;
    }
}
