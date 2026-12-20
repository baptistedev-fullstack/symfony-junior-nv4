<?php

namespace App\Entity;

use App\Photo\Visibility;
use App\Repository\AlbumRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Clock\DatePoint;

#[ORM\Entity(repositoryClass: AlbumRepository::class)]
class Album
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private DatePoint $createdAt;

    public function __construct(
        #[ORM\Column(length: 120)]
        private string $title,
        #[ORM\Column(length: 140, unique: true)]
        private string $slug,
        #[ORM\Column(enumType: Visibility::class)]
        private Visibility $visibility,
        DatePoint $createdAt,
    ) {
        // Doctrine enregistre l'heure sans fuseau : on convertit une fois pour toutes en UTC.
        $this->createdAt = $createdAt->setTimezone(new \DateTimeZone('UTC'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function getVisibility(): Visibility
    {
        return $this->visibility;
    }

    public function getCreatedAt(): DatePoint
    {
        return $this->createdAt;
    }
}
