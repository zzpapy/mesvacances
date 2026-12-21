<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Entity;

use App\Repository\VoyageRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: VoyageRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_voyage_stripe_session', columns: ['stripe_session'])]
class Voyage
{
    /** Essai gratuit : durée en jours et nombre maximal de photos. */
    public const ESSAI_JOURS = 7;
    public const ESSAI_PHOTOS = 15;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 32, unique: true)]
    private string $code;

    #[ORM\Column(length: 32, unique: true)]
    private string $codeGestion;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank(message: 'Donne un nom à ton voyage.')]
    #[Assert\Length(max: 120)]
    private ?string $nom = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull(message: 'Indique la date de départ.')]
    private ?\DateTimeImmutable $dateDebut = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    #[Assert\NotNull(message: 'Indique la date de retour.')]
    #[Assert\GreaterThanOrEqual(propertyPath: 'dateDebut', message: 'Le retour doit être après le départ.')]
    private ?\DateTimeImmutable $dateFin = null;

    #[ORM\Column(length: 160, nullable: true)]
    #[Assert\Length(max: 160)]
    private ?string $lieuNom = null;

    #[ORM\Column(nullable: true)]
    private ?float $lieuLat = null;

    #[ORM\Column(nullable: true)]
    private ?float $lieuLng = null;

    /** Mise en page choisie pour le livre : 'auto' ou 'canevas' (null tant qu'elle n'est pas choisie). */
    #[ORM\Column(length: 10, nullable: true)]
    private ?string $miseEnPage = null;

    /** Mise en page du canevas utilisée pour le livre (null = la première). */
    #[ORM\Column(length: 60, nullable: true)]
    private ?string $maquetteActive = null;

    #[ORM\Column(length: 120, nullable: true)]
    private ?string $titreLivre = null;

    #[ORM\Column(length: 160, nullable: true)]
    private ?string $sousTitreLivre = null;

    /** Session de paiement Stripe qui a servi à créer ce voyage (un paiement = un voyage). */
    #[ORM\Column(length: 120, nullable: true)]
    private ?string $stripeSession = null;

    /** Voyage d'essai gratuit : limité dans le temps et en photos, sans livre ni albums. */
    #[ORM\Column(options: ['default' => false])]
    private bool $essai = false;

    /** Organisateur du voyage (son compte). */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?User $organisateur = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, Photo> */
    #[ORM\OneToMany(targetEntity: Photo::class, mappedBy: 'voyage', cascade: ['remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['prisLe' => 'ASC', 'id' => 'ASC'])]
    private Collection $photos;

    public function __construct()
    {
        $this->code = bin2hex(random_bytes(8));
        $this->codeGestion = bin2hex(random_bytes(12));
        $this->createdAt = new \DateTimeImmutable();
        $this->photos = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStripeSession(): ?string
    {
        return $this->stripeSession;
    }

    public function setStripeSession(?string $stripeSession): static
    {
        $this->stripeSession = $stripeSession;

        return $this;
    }

    public function isEssai(): bool
    {
        return $this->essai;
    }

    public function getOrganisateur(): ?User
    {
        return $this->organisateur;
    }

    public function setOrganisateur(?User $organisateur): static
    {
        $this->organisateur = $organisateur;

        return $this;
    }

    public function setEssai(bool $essai): static
    {
        $this->essai = $essai;

        return $this;
    }

    public function getEssaiFin(): \DateTimeImmutable
    {
        return $this->createdAt->modify('+'.self::ESSAI_JOURS.' days');
    }

    /** Vrai si c'est un essai dont les 7 jours sont écoulés. */
    public function essaiTermine(): bool
    {
        return $this->essai && new \DateTimeImmutable() > $this->getEssaiFin();
    }

    public function essaiJoursRestants(): int
    {
        $reste = $this->getEssaiFin()->getTimestamp() - time();

        return max(0, (int) ceil($reste / 86400));
    }

    public function essaiPhotosRestantes(): int
    {
        return max(0, self::ESSAI_PHOTOS - $this->photos->count());
    }

    /** Vrai si on peut encore ajouter des photos (toujours vrai hors essai). */
    public function envoiOuvert(): bool
    {
        return !$this->essai || (!$this->essaiTermine() && $this->essaiPhotosRestantes() > 0);
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getCodeGestion(): string
    {
        return $this->codeGestion;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(?string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getDateDebut(): ?\DateTimeImmutable
    {
        return $this->dateDebut;
    }

    public function setDateDebut(?\DateTimeImmutable $dateDebut): static
    {
        $this->dateDebut = $dateDebut;

        return $this;
    }

    public function getDateFin(): ?\DateTimeImmutable
    {
        return $this->dateFin;
    }

    public function setDateFin(?\DateTimeImmutable $dateFin): static
    {
        $this->dateFin = $dateFin;

        return $this;
    }

    public function getLieuNom(): ?string
    {
        return $this->lieuNom;
    }

    public function setLieuNom(?string $lieuNom): static
    {
        $this->lieuNom = $lieuNom;

        return $this;
    }

    public function getLieuLat(): ?float
    {
        return $this->lieuLat;
    }

    public function setLieuLat(?float $lieuLat): static
    {
        $this->lieuLat = $lieuLat;

        return $this;
    }

    public function getLieuLng(): ?float
    {
        return $this->lieuLng;
    }

    public function setLieuLng(?float $lieuLng): static
    {
        $this->lieuLng = $lieuLng;

        return $this;
    }

    public function getMiseEnPage(): ?string
    {
        return $this->miseEnPage;
    }

    public function setMiseEnPage(?string $miseEnPage): static
    {
        $this->miseEnPage = $miseEnPage;

        return $this;
    }

    public function getMaquetteActive(): ?string
    {
        return $this->maquetteActive;
    }

    public function setMaquetteActive(?string $maquetteActive): static
    {
        $this->maquetteActive = $maquetteActive;

        return $this;
    }

    public function getTitreLivre(): ?string
    {
        return $this->titreLivre;
    }

    public function setTitreLivre(?string $titreLivre): static
    {
        $this->titreLivre = $titreLivre;

        return $this;
    }

    public function getSousTitreLivre(): ?string
    {
        return $this->sousTitreLivre;
    }

    public function setSousTitreLivre(?string $sousTitreLivre): static
    {
        $this->sousTitreLivre = $sousTitreLivre;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /** @return Collection<int, Photo> */
    public function getPhotos(): Collection
    {
        return $this->photos;
    }
}
