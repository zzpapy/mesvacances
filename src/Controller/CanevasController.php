<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Controller;

use App\Entity\PageCanevas;
use App\Entity\Voyage;
use App\Repository\PageCanevasRepository;
use App\Repository\VoyageRepository;
use App\Service\Albums;
use App\Service\Fonds;
use App\Service\JoursVoyage;
use App\Service\TextesCanevas;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Mise en page « canevas » du livre : des pages sur lesquelles on place des rectangles qui reçoivent les photos.
 */
class CanevasController extends AbstractController
{
    private const MAX_BLOCS = 40;
    private const TAILLE_MINI = 2.0; // % de la page

    public function __construct(
        private readonly VoyageRepository $voyages,
        private readonly PageCanevasRepository $pages,
        private readonly EntityManagerInterface $em,
        private readonly Albums $albums,
        private readonly Fonds $fonds,
        private readonly TextesCanevas $textes,
    ) {
    }

    #[Route('/gestion/{codeGestion}/livre/choix', name: 'livre_choix', requirements: ['codeGestion' => '[a-f0-9]{24}'])]
    public function choix(string $codeGestion): Response
    {
        $voyage = $this->voyage($codeGestion);

        return $this->render('livre/choix.html.twig', [
            'voyage' => $voyage,
            'album' => $this->albums->courant($voyage),
        ]);
    }

    #[Route('/gestion/{codeGestion}/canevas', name: 'canevas', requirements: ['codeGestion' => '[a-f0-9]{24}'])]
    public function editeur(string $codeGestion, Request $request, JoursVoyage $jours): Response
    {
        $voyage = $this->voyage($codeGestion);
        $album = $this->albums->courant($voyage, $request->query->get('m'));
        $album->setMode('canevas');

        $pages = $this->pages->duVoyage($voyage, $album->getNom());
        if ([] === $pages) {
            $pages = [$this->creerPage($voyage, 0, $album->getNom())];
        }
        $this->em->flush();

        $adresses = [];
        foreach ($voyage->getPhotos() as $photo) {
            $adresses[$photo->getId()] = [
                'm' => $this->generateUrl('photo', ['code' => $voyage->getCode(), 'id' => $photo->getId(), 'taille' => 'm']),
            ];
        }

        return $this->render('livre/canevas.html.twig', [
            'voyage' => $voyage,
            'album' => $album,
            'pages' => $pages,
            'jours' => $jours->construire($voyage),
            'adresses' => $adresses,
            'albums' => $this->albums->liste($voyage),
            'fondsConfig' => Fonds::configuration(),
            'polices' => TextesCanevas::POLICES,
        ]);
    }

    #[Route('/gestion/{codeGestion}/canevas/maquette/supprimer', name: 'canevas_maquette_supprimer', requirements: ['codeGestion' => '[a-f0-9]{24}'], methods: ['POST'])]
    public function supprimerMaquette(string $codeGestion): JsonResponse
    {
        $voyage = $this->voyage($codeGestion);
        $this->albums->supprimer($this->albums->courant($voyage));
        $reste = $this->albums->courant($voyage);

        return new JsonResponse(['ok' => true, 'url' => $this->generateUrl('canevas', ['codeGestion' => $codeGestion, 'm' => $reste->getNom()])]);
    }

    #[Route('/gestion/{codeGestion}/canevas/page/ajouter', name: 'canevas_ajouter', requirements: ['codeGestion' => '[a-f0-9]{24}'], methods: ['POST'])]
    public function ajouter(string $codeGestion): JsonResponse
    {
        $voyage = $this->voyage($codeGestion);
        $maquette = $this->albums->courant($voyage)->getNom();
        $existantes = $this->pages->duVoyage($voyage, $maquette);
        $page = $this->creerPage($voyage, count($existantes), $maquette);
        $this->em->flush();

        return new JsonResponse(['ok' => true, 'id' => $page->getId()]);
    }

    #[Route('/gestion/{codeGestion}/canevas/page/{id}', name: 'canevas_page', requirements: ['codeGestion' => '[a-f0-9]{24}', 'id' => '\d+'], methods: ['POST'])]
    public function enregistrer(string $codeGestion, int $id, Request $request): JsonResponse
    {
        $voyage = $this->voyage($codeGestion);
        $page = $this->page($voyage, $id);

        $donnees = json_decode($request->getContent(), true);
        $blocs = is_array($donnees) && is_array($donnees['blocs'] ?? null) ? $donnees['blocs'] : [];

        $page->setBlocs($this->nettoyer($voyage, $blocs));
        $page->setTextes($this->textes->nettoyer($donnees['textes'] ?? []));
        $page->setFond($this->fonds->nettoyer($donnees['fond'] ?? null, array_keys($this->identifiantsPhotos($voyage))));
        $this->em->flush();

        return new JsonResponse(['ok' => true]);
    }

    #[Route('/gestion/{codeGestion}/canevas/page/{id}/supprimer', name: 'canevas_supprimer', requirements: ['codeGestion' => '[a-f0-9]{24}', 'id' => '\d+'], methods: ['POST'])]
    public function supprimer(string $codeGestion, int $id): JsonResponse
    {
        $voyage = $this->voyage($codeGestion);
        $page = $this->page($voyage, $id);
        $maquette = $page->getMaquette();
        $this->em->remove($page);
        $this->em->flush();
        $this->renumeroter($voyage, $maquette);

        return new JsonResponse(['ok' => true]);
    }

    #[Route('/gestion/{codeGestion}/canevas/page/{id}/deplacer', name: 'canevas_deplacer', requirements: ['codeGestion' => '[a-f0-9]{24}', 'id' => '\d+'], methods: ['POST'])]
    public function deplacer(string $codeGestion, int $id, Request $request): JsonResponse
    {
        $voyage = $this->voyage($codeGestion);
        $donnees = json_decode($request->getContent(), true);
        $sens = is_array($donnees) && ($donnees['sens'] ?? 0) < 0 ? -1 : 1;

        $liste = $this->pages->duVoyage($voyage, $this->page($voyage, $id)->getMaquette());
        foreach ($liste as $index => $page) {
            if ($page->getId() === $id) {
                $voisin = $index + $sens;
                if (isset($liste[$voisin])) {
                    [$liste[$index], $liste[$voisin]] = [$liste[$voisin], $liste[$index]];
                }
                break;
            }
        }
        foreach ($liste as $position => $page) {
            $page->setPosition($position);
        }
        $this->em->flush();

        return new JsonResponse(['ok' => true]);
    }

    /** @return array<int, true> */
    private function identifiantsPhotos(Voyage $voyage): array
    {
        $identifiants = [];
        foreach ($voyage->getPhotos() as $photo) {
            $identifiants[$photo->getId()] = true;
        }

        return $identifiants;
    }

    private function creerPage(Voyage $voyage, int $position, string $maquette): PageCanevas
    {
        $page = (new PageCanevas())->setVoyage($voyage)->setMaquette($maquette)->setPosition($position)->setBlocs([]);
        $this->em->persist($page);

        return $page;
    }

    private function renumeroter(Voyage $voyage, string $maquette): void
    {
        foreach ($this->pages->duVoyage($voyage, $maquette) as $position => $page) {
            $page->setPosition($position);
        }
        $this->em->flush();
    }

    /**
     * Ne garde que des rectangles valides (dans la page) et des photos qui appartiennent bien à ce voyage.
     *
     * @param array<mixed> $blocs
     *
     * @return list<array{x: float, y: float, w: float, h: float, photo: ?int}>
     */
    private function nettoyer(Voyage $voyage, array $blocs): array
    {
        $identifiants = [];
        foreach ($voyage->getPhotos() as $photo) {
            $identifiants[$photo->getId()] = true;
        }

        $propres = [];
        foreach (array_slice($blocs, 0, self::MAX_BLOCS) as $bloc) {
            if (!is_array($bloc)) {
                continue;
            }
            $x = $this->pourcent($bloc['x'] ?? null);
            $y = $this->pourcent($bloc['y'] ?? null);
            $w = $this->pourcent($bloc['w'] ?? null);
            $h = $this->pourcent($bloc['h'] ?? null);
            if (null === $x || null === $y || null === $w || null === $h) {
                continue;
            }
            $w = min(max($w, self::TAILLE_MINI), 100 - $x);
            $h = min(max($h, self::TAILLE_MINI), 100 - $y);
            if ($w < self::TAILLE_MINI || $h < self::TAILLE_MINI) {
                continue;
            }
            $photo = isset($bloc['photo']) && is_numeric($bloc['photo']) ? (int) $bloc['photo'] : null;
            $propres[] = [
                'x' => round($x, 2),
                'y' => round($y, 2),
                'w' => round($w, 2),
                'h' => round($h, 2),
                'photo' => null !== $photo && isset($identifiants[$photo]) ? $photo : null,
            ];
        }

        return $propres;
    }

    private function pourcent(mixed $valeur): ?float
    {
        if (!is_numeric($valeur)) {
            return null;
        }

        return min(max((float) $valeur, 0.0), 100.0);
    }

    private function voyage(string $codeGestion): Voyage
    {
        return $this->voyages->findOneBy(['codeGestion' => $codeGestion]) ?? throw $this->createNotFoundException();
    }

    private function page(Voyage $voyage, int $id): PageCanevas
    {
        $page = $this->pages->find($id);
        if (null === $page || $page->getVoyage()?->getId() !== $voyage->getId()) {
            throw $this->createNotFoundException();
        }

        return $page;
    }
}
