<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Entity;

use App\Repository\CopieLivreRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Copie figée du livre : un PDF daté, conservé dans var/copies/<voyage>/.
 */
#[ORM\Entity(repositoryClass: CopieLivreRepository::class)]
#[ORM\Table(name: 'copie_livre')]
class CopieLivre
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Voyage $voyage = null;

    #[ORM\Column(length: 120)]
    private string $nom = '';

    #[ORM\Column(length: 60)]
    private string $fichier = '';

    #[ORM\Column]
    private int $taille = 0;

    #[ORM\Column]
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
        $this->nom = $nom;

        return $this;
    }

    public function getFichier(): string
    {
        return $this->fichier;
    }

    public function setFichier(string $fichier): static
    {
        $this->fichier = $fichier;

        return $this;
    }

    public function getTaille(): int
    {
        return $this->taille;
    }

    public function setTaille(int $taille): static
    {
        $this->taille = $taille;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
