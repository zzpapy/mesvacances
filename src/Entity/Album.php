<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Entity;

use App\Repository\AlbumRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Un album d'un voyage : son titre, son mode de mise en page, les textes des jours et (en mode canevas) ses pages.
 * Un voyage peut avoir plusieurs albums : chaque copie est un album à part, modifiable.
 * Le nom relie l'album à ses pages de canevas (PageCanevas::maquette).
 */
#[ORM\Entity(repositoryClass: AlbumRepository::class)]
#[ORM\Table(name: 'album')]
#[ORM\UniqueConstraint(name: 'uniq_album_voyage_nom', columns: ['voyage_id', 'nom'])]
class Album
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Voyage $voyage = null;

    #[ORM\Column(length: 60)]
    private string $nom = '';

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $titre = null;

    #[ORM\Column(length: 160, nullable: true)]
    private ?string $sousTitre = null;

    /** 'auto' ou 'canevas' */
    #[ORM\Column(length: 10, options: ['default' => 'auto'])]
    private string $mode = 'auto';

    /** @var array<string, string> texte de chaque jour, clé Y-m-d */
    #[ORM\Column(type: Types::JSON)]
    private array $textes = [];

    /**
     * Arrière-plan de l'album (voir App\Service\Fonds) ; null = fond blanc.
     *
     * @var array<string, mixed>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $fond = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getVoyage(): ?Voyage
    {
        return $this->voyage;
    }

    public function setVoyage(?Voyage $voyage): static
    {
        $this->voyage = $voyage;

        return $this;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = mb_substr($nom, 0, 60);

        return $this;
    }

    public function getTitre(): ?string
    {
        return $this->titre;
    }

    public function setTitre(?string $titre): static
    {
        $this->titre = $titre;

        return $this;
    }

    public function getSousTitre(): ?string
    {
        return $this->sousTitre;
    }

    public function setSousTitre(?string $sousTitre): static
    {
        $this->sousTitre = $sousTitre;

        return $this;
    }

    public function getMode(): string
    {
        return $this->mode;
    }

    public function setMode(string $mode): static
    {
        $this->mode = 'canevas' === $mode ? 'canevas' : 'auto';

        return $this;
    }

    /** @return array<string, string> */
    public function getTextes(): array
    {
        return $this->textes;
    }

    /** @param array<string, string> $textes */
    public function setTextes(array $textes): static
    {
        $this->textes = $textes;

        return $this;
    }

    public function setTexte(string $jour, string $texte): static
    {
        if ('' === $texte) {
            unset($this->textes[$jour]);
        } else {
            $this->textes[$jour] = $texte;
        }

        return $this;
    }

    /** @return array<string, mixed>|null */
    public function getFond(): ?array
    {
        return $this->fond;
    }

    /** @param array<string, mixed>|null $fond */
    public function setFond(?array $fond): static
    {
        $this->fond = $fond;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
