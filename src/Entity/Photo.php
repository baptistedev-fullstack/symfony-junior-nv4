<?php

namespace App\Entity;

use App\Photo\ImageFormat;
use App\Photo\ThumbnailSize;
use App\Repository\PhotoRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Uid\Uuid;

// Le même fichier une seule fois par album : sha256 porte sur les octets ré-encodés.
#[ORM\Entity(repositoryClass: PhotoRepository::class)]
#[ORM\UniqueConstraint(name: 'photo_album_sha256', columns: ['album_id', 'sha256'])]
class Photo
{
    // Créé par l'application et non par la base : il nomme les fichiers, écrits avant l'enregistrement.
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column]
    private DatePoint $createdAt;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Album $album,
        #[ORM\Column(enumType: ImageFormat::class)]
        private ImageFormat $format,
        #[ORM\Column]
        private int $width,
        #[ORM\Column]
        private int $height,
        /** Taille du fichier gardé, en octets. */
        #[ORM\Column]
        private int $size,
        #[ORM\Column(length: 64)]
        private string $sha256,
        DatePoint $createdAt,
        #[ORM\Column(length: 200, nullable: true)]
        private ?string $caption = null,
    ) {
        $this->id = Uuid::v7();
        // Doctrine enregistre l'heure sans fuseau : on convertit une fois pour toutes en UTC.
        $this->createdAt = $createdAt->setTimezone(new \DateTimeZone('UTC'));
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getAlbum(): Album
    {
        return $this->album;
    }

    public function getFormat(): ImageFormat
    {
        return $this->format;
    }

    public function getWidth(): int
    {
        return $this->width;
    }

    public function getHeight(): int
    {
        return $this->height;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function getSha256(): string
    {
        return $this->sha256;
    }

    public function getCaption(): ?string
    {
        return $this->caption;
    }

    public function getCreatedAt(): DatePoint
    {
        return $this->createdAt;
    }

    /**
     * Largeur réelle de la miniature : le navigateur choisit dans srcset d'après elle.
     */
    public function thumbnailWidth(ThumbnailSize $size): int
    {
        return $size->fit($this->width, $this->height)[0];
    }

    /**
     * Texte alternatif : la légende, ou à défaut la place de la photo dans son album.
     */
    public function altText(int $position): string
    {
        return $this->caption ?? \sprintf('Photo %d de l\'album %s', $position, $this->album->getTitle());
    }
}
