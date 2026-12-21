<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Controller;

use App\Entity\Album;
use App\Entity\Voyage;
use App\Repository\PageCanevasRepository;
use App\Repository\VoyageRepository;
use App\Service\Albums;
use App\Service\CarteStatique;
use App\Service\Fonds;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * « Mes albums » : les albums de chaque voyage (copies comprises), qu'on rouvre et qu'on modifie.
 */
class AlbumController extends AbstractController
{
    public function __construct(
        private readonly VoyageRepository $voyages,
        private readonly Albums $albums,
        private readonly PageCanevasRepository $pages,
        private readonly CarteStatique $cartes,
        private readonly Fonds $fonds,
        private readonly EntityManagerInterface $em,
        #[Autowire('%kernel.environment%')]
        private readonly string $environnement,
    ) {
    }

    /**
     * Tous les voyages de la base avec leurs albums. Réservé à l'environnement de développement :
     * sans comptes, cette liste montrerait les liens de gestion de tout le monde.
     */
    #[Route('/albums', name: 'mes_albums')]
    public function tous(): Response
    {
        if ('dev' !== $this->environnement) {
            throw $this->createNotFoundException();
        }

        $fiches = [];
        foreach ($this->voyages->findBy([], ['id' => 'DESC']) as $voyage) {
            $fiches[] = $this->fiche($voyage);
        }

        return $this->render('albums/tous.html.twig', ['fiches' => $fiches]);
    }

    #[Route('/gestion/{codeGestion}/albums', name: 'albums_voyage', requirements: ['codeGestion' => '[a-f0-9]{24}'])]
    public function voyage(string $codeGestion): Response
    {
        return $this->render('albums/voyage.html.twig', ['fiche' => $this->fiche($this->voyageDe($codeGestion))]);
    }

    #[Route('/gestion/{codeGestion}/albums/{id}/ouvrir', name: 'album_ouvrir', requirements: ['codeGestion' => '[a-f0-9]{24}', 'id' => '\d+'])]
    public function ouvrir(string $codeGestion, int $id): RedirectResponse
    {
        $album = $this->album($this->voyageDe($codeGestion), $id);

        return $this->redirectToRoute('canevas' === $album->getMode() ? 'canevas' : 'livre', ['codeGestion' => $codeGestion, 'm' => $album->getNom()]);
    }

    /** Copie l'album en cours depuis la barre d'outils de l'édition. */
    #[Route('/gestion/{codeGestion}/albums/copier', name: 'album_copier', requirements: ['codeGestion' => '[a-f0-9]{24}'], methods: ['POST'])]
    public function copierEnCours(string $codeGestion): JsonResponse
    {
        $voyage = $this->voyageDe($codeGestion);
        $source = $this->albums->courant($voyage);
        $nomSource = $source->getNom();
        $copie = $this->albums->copier($source);
        // l'album affiché reste celui qu'on est en train d'éditer
        $this->albums->courant($voyage, $nomSource);

        return new JsonResponse(['ok' => true, 'nom' => $copie->getNom()]);
    }

    #[Route('/gestion/{codeGestion}/albums/{id}/renommer', name: 'album_renommer', requirements: ['codeGestion' => '[a-f0-9]{24}', 'id' => '\d+'], methods: ['POST'])]
    public function renommer(string $codeGestion, int $id, Request $request): RedirectResponse
    {
        $album = $this->album($this->voyageDe($codeGestion), $id);
        if (!$this->albums->renommer($album, (string) $request->request->get('nom', ''))) {
            $this->addFlash('erreur', 'Ce nom est vide ou déjà utilisé par un autre album.');
        }

        return $this->redirectToRoute('albums_voyage', ['codeGestion' => $codeGestion]);
    }

    #[Route('/gestion/{codeGestion}/albums/{id}/supprimer', name: 'album_supprimer', requirements: ['codeGestion' => '[a-f0-9]{24}', 'id' => '\d+'], methods: ['POST'])]
    public function supprimer(string $codeGestion, int $id, Request $request): RedirectResponse
    {
        $this->albums->supprimer($this->album($this->voyageDe($codeGestion), $id));
        if ('tous' === $request->request->get('retour') && 'dev' === $this->environnement) {
            return $this->redirectToRoute('mes_albums');
        }

        return $this->redirectToRoute('albums_voyage', ['codeGestion' => $codeGestion]);
    }

    /**
     * @return array{voyage: Voyage, albums: list<Album>, pages: array<int, int>, carte: bool}
     */
    /** Arrière-plan de l'album en cours (celui de la page « m » si elle est donnée) ; fond null = blanc. */
    #[Route('/gestion/{codeGestion}/album/fond', name: 'album_fond', requirements: ['codeGestion' => '[a-f0-9]{24}'], methods: ['POST'])]
    public function fond(string $codeGestion, Request $request): JsonResponse
    {
        $voyage = $this->voyageDe($codeGestion);
        $album = $this->albums->courant($voyage, $request->query->get('m'));
        $donnees = json_decode($request->getContent(), true);

        $ids = [];
        foreach ($voyage->getPhotos() as $photo) {
            $ids[] = $photo->getId();
        }
        $album->setFond($this->fonds->nettoyer(is_array($donnees) ? ($donnees['fond'] ?? null) : null, $ids));
        $this->em->flush();

        return new JsonResponse(['ok' => true]);
    }

    private function fiche(Voyage $voyage): array
    {
        $liste = $this->albums->liste($voyage);
        $pages = [];
        foreach ($liste as $album) {
            $pages[(int) $album->getId()] = count($this->pages->duVoyage($voyage, $album->getNom()));
        }

        return ['voyage' => $voyage, 'albums' => $liste, 'pages' => $pages, 'carte' => $this->cartes->existe($voyage)];
    }

    private function voyageDe(string $codeGestion): Voyage
    {
        return $this->voyages->findOneBy(['codeGestion' => $codeGestion]) ?? throw $this->createNotFoundException();
    }

    private function album(Voyage $voyage, int $id): Album
    {
        return $this->albums->parId($voyage, $id) ?? throw $this->createNotFoundException();
    }
}
