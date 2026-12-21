<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Service;

use App\Entity\Album;
use App\Entity\PageCanevas;
use App\Entity\Voyage;
use App\Repository\AlbumRepository;
use App\Repository\JourTexteRepository;
use App\Repository\PageCanevasRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Gère les albums d'un voyage : liste, album en cours d'édition, copie, renommage, suppression.
 */
final class Albums
{
    public const PREMIER = 'Album 1';

    public function __construct(
        private readonly AlbumRepository $albums,
        private readonly PageCanevasRepository $pages,
        private readonly JourTexteRepository $anciensTextes,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /** @return list<Album> les albums du voyage (peut être vide) */
    public function liste(Voyage $voyage): array
    {
        return $this->albums->duVoyage($voyage);
    }

    /**
     * Crée le premier album d'un voyage qui n'en a pas : il reprend le titre, les textes et la mise en page
     * déjà enregistrés avant l'existence des albums (rien si le voyage a été remis à zéro).
     *
     * @return list<Album>
     */
    private function creerPremier(Voyage $voyage): array
    {
        $noms = $this->pages->maquettes($voyage);
        if ([] === $noms) {
            $noms = [self::PREMIER];
        }

        foreach ($noms as $index => $nom) {
            $album = (new Album())->setVoyage($voyage)->setNom($nom);
            if (0 === $index) {
                $album->setTitre($voyage->getTitreLivre())->setSousTitre($voyage->getSousTitreLivre());
                $album->setMode($voyage->getMiseEnPage() ?? 'auto');
                $textes = [];
                foreach ($this->anciensTextes->findBy(['voyage' => $voyage]) as $texte) {
                    $textes[$texte->getJour()->format('Y-m-d')] = $texte->getTexte();
                }
                $album->setTextes($textes);
            } else {
                $album->setMode('canevas');
            }
            $this->em->persist($album);
        }
        if ('canevas' === $voyage->getMiseEnPage() && null === $voyage->getMaquetteActive()) {
            $voyage->setMaquetteActive($noms[0]);
        }
        $this->em->flush();

        return $this->albums->duVoyage($voyage);
    }

    /** L'album demandé par son nom, sinon celui en cours d'édition, sinon le premier. Il devient l'album en cours. */
    public function courant(Voyage $voyage, ?string $nom = null): Album
    {
        $liste = $this->liste($voyage);
        if ([] === $liste) {
            $liste = $this->creerPremier($voyage);
        }
        $choisi = null;
        foreach ([$nom, $voyage->getMaquetteActive()] as $voulu) {
            foreach ($liste as $album) {
                if (null !== $voulu && $album->getNom() === $voulu) {
                    $choisi = $album;
                    break 2;
                }
            }
        }
        $choisi ??= $liste[0];

        if ($voyage->getMaquetteActive() !== $choisi->getNom()) {
            $voyage->setMaquetteActive($choisi->getNom());
            $this->em->flush();
        }

        return $choisi;
    }

    public function parId(Voyage $voyage, int $id): ?Album
    {
        $album = $this->albums->find($id);

        return null !== $album && $album->getVoyage()?->getId() === $voyage->getId() ? $album : null;
    }

    /** Copie complète : titres, textes des jours, mode et pages du canevas. La copie devient l'album en cours. */
    public function copier(Album $source): Album
    {
        $voyage = $source->getVoyage();
        $copie = (new Album())
            ->setVoyage($voyage)
            ->setNom($this->nomLibre($voyage, 'Copie de '.$source->getNom()))
            ->setTitre($source->getTitre())
            ->setSousTitre($source->getSousTitre())
            ->setMode($source->getMode())
            ->setTextes($source->getTextes())
            ->setFond($source->getFond());
        $this->em->persist($copie);

        foreach ($this->pages->duVoyage($voyage, $source->getNom()) as $position => $page) {
            $nouvelle = (new PageCanevas())->setVoyage($voyage)->setMaquette($copie->getNom())->setPosition($position)->setBlocs($page->getBlocs())->setFond($page->getFond())->setTextes($page->getTextes());
            $this->em->persist($nouvelle);
        }
        $voyage->setMaquetteActive($copie->getNom());
        $this->em->flush();

        return $copie;
    }

    /**
     * Supprime l'album et ses pages. Si c'était le dernier, le voyage repart de zéro :
     * un album vide sera créé à la prochaine ouverture de « Créer le livre ».
     */
    public function supprimer(Album $album): void
    {
        $voyage = $album->getVoyage();
        $liste = $this->albums->duVoyage($voyage);

        foreach ($this->pages->duVoyage($voyage, $album->getNom()) as $page) {
            $this->em->remove($page);
        }
        $this->em->remove($album);

        if (count($liste) < 2) {
            // plus d'album : on efface aussi ce qui datait d'avant les albums, sinon il réapparaîtrait
            $voyage->setMaquetteActive(null)->setTitreLivre(null)->setSousTitreLivre(null)->setMiseEnPage(null);
            foreach ($this->anciensTextes->findBy(['voyage' => $voyage]) as $texte) {
                $this->em->remove($texte);
            }
        } elseif ($voyage->getMaquetteActive() === $album->getNom()) {
            foreach ($liste as $autre) {
                if ($autre !== $album) {
                    $voyage->setMaquetteActive($autre->getNom());
                    break;
                }
            }
        }
        $this->em->flush();
    }

    /** @return bool false si le nom est vide ou déjà pris */
    public function renommer(Album $album, string $nouveau): bool
    {
        $nouveau = mb_substr(trim(str_replace(["\r", "\n"], ' ', $nouveau)), 0, 60);
        if ('' === $nouveau) {
            return false;
        }
        if ($nouveau === $album->getNom()) {
            return true;
        }
        foreach ($this->albums->duVoyage($album->getVoyage()) as $autre) {
            if ($autre->getNom() === $nouveau) {
                return false;
            }
        }

        $voyage = $album->getVoyage();
        foreach ($this->pages->duVoyage($voyage, $album->getNom()) as $page) {
            $page->setMaquette($nouveau);
        }
        if ($voyage->getMaquetteActive() === $album->getNom()) {
            $voyage->setMaquetteActive($nouveau);
        }
        $album->setNom($nouveau);
        $this->em->flush();

        return true;
    }

    private function nomLibre(Voyage $voyage, string $souhaite): string
    {
        $pris = array_map(static fn (Album $a): string => $a->getNom(), $this->albums->duVoyage($voyage));
        $base = mb_substr($souhaite, 0, 52);
        $nom = $base;
        for ($i = 2; in_array($nom, $pris, true); ++$i) {
            $nom = $base.' ('.$i.')';
        }

        return $nom;
    }
}
