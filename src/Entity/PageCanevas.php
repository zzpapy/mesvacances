<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Entity;

use App\Repository\PageCanevasRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une page du canevas : des rectangles (position et taille en % de la page) qui reçoivent chacun une photo.
 * Chaque bloc : {x, y, w, h, photo} avec photo = identifiant d'une photo du voyage ou null.
 */
#[ORM\Entity(repositoryClass: PageCanevasRepository::class)]
#[ORM\Table(name: 'page_canevas')]
class PageCanevas
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Voyage $voyage = null;

    /** Nom de la mise en page à laquelle appartient cette page (un voyage peut en avoir plusieurs). */
    #[ORM\Column(length: 60, options: ['default' => 'Mise en page 1'])]
    private string $maquette = 'Mise en page 1';

    #[ORM\Column]
    private int $position = 0;

    /** @var list<array{x: float, y: float, w: float, h: float, photo: ?int}> */
    #[ORM\Column(type: Types::JSON)]
    private array $blocs = [];

    /**
     * Arrière-plan propre à cette page (voir App\Service\Fonds) ; null = celui de l'album.
     *
     * @var array<string, mixed>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    private ?array $fond = null;

    /**
     * Zones de texte, au-dessus des photos. Position et taille en % de la page, rotation en degrés,
     * taille de la police en % de la largeur de la page (voir App\Service\TextesCanevas).
     *
     * @var list<array<string, mixed>>
     */
    #[ORM\Column(type: Types::JSON, options: ['default' => '[]'])]
    private array $textes = [];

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

    public function getMaquette(): string
    {
        return $this->maquette;
    }

    public function setMaquette(string $maquette): static
    {
        $this->maquette = $maquette;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    /** @return list<array{x: float, y: float, w: float, h: float, photo: ?int}> */
    public function getBlocs(): array
    {
        return $this->blocs;
    }

    /** @param list<array{x: float, y: float, w: float, h: float, photo: ?int}> $blocs */
    public function setBlocs(array $blocs): static
    {
        $this->blocs = $blocs;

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

    /** @return list<array<string, mixed>> */
    public function getTextes(): array
    {
        return $this->textes;
    }

    /** @param list<array<string, mixed>> $textes */
    public function setTextes(array $textes): static
    {
        $this->textes = $textes;

        return $this;
    }
}
