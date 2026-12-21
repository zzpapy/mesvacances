<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Controller;

use App\Entity\Voyage;
use App\Repository\VoyageRepository;
use App\Service\Albums;
use App\Service\CarteStatique;
use App\Service\Fonds;
use App\Service\JoursVoyage;
use App\Service\LivrePdf;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\String\Slugger\AsciiSlugger;

class LivreController extends AbstractController
{
    public function __construct(private readonly VoyageRepository $voyages, private readonly Albums $albums)
    {
    }

    #[Route('/gestion/{codeGestion}/livre', name: 'livre', requirements: ['codeGestion' => '[a-f0-9]{24}'])]
    public function apercu(string $codeGestion, Request $request, JoursVoyage $jours, CarteStatique $cartes, EntityManagerInterface $em): Response
    {
        $voyage = $this->voyage($codeGestion);
        $album = $this->albums->courant($voyage, $request->query->get('m'));
        $liste = $jours->construire($voyage);

        $album->setMode('auto');
        $em->flush();

        // Si la carte de la destination n'a pas pu être téléchargée à la création, on réessaie ici.
        if (null !== $voyage->getLieuLat() && !$cartes->existe($voyage)) {
            try {
                $cartes->generer($voyage);
            } catch (\Throwable) {
            }
        }

        $premiere = $voyage->getPhotos()->first();

        return $this->render('livre/apercu.html.twig', [
            'voyage' => $voyage,
            'album' => $album,
            'jours' => $liste,
            'points' => $jours->lieux($liste),
            'carteStatique' => $cartes->existe($voyage),
            'textes' => $album->getTextes(),
            'premiere' => false === $premiere ? null : $premiere,
            'fondsConfig' => Fonds::configuration(),
            'photosFond' => $this->photosFond($voyage),
        ]);
    }

    #[Route('/gestion/{codeGestion}/livre.pdf', name: 'livre_pdf', requirements: ['codeGestion' => '[a-f0-9]{24}'])]
    public function pdf(string $codeGestion, Request $request, LivrePdf $livrePdf): Response
    {
        $voyage = $this->voyage($codeGestion);
        $contenu = $livrePdf->livre($voyage, $request->query->get('m'));

        $nom = (new AsciiSlugger())->slug($voyage->getNom())->toString() ?: 'livre';

        return new Response($contenu, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="livre-'.$nom.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    #[Route('/gestion/{codeGestion}/livre/titre', name: 'livre_titre', requirements: ['codeGestion' => '[a-f0-9]{24}'], methods: ['POST'])]
    public function titre(string $codeGestion, Request $request, EntityManagerInterface $em): JsonResponse
    {
        $voyage = $this->voyage($codeGestion);
        $donnees = $this->donnees($request);

        $titre = $this->nettoyer($donnees['titre'] ?? '', 120);
        $sousTitre = $this->nettoyer($donnees['sousTitre'] ?? '', 160);

        $album = $this->albums->courant($voyage);
        $album->setTitre('' === $titre ? null : $titre);
        $album->setSousTitre('' === $sousTitre ? null : $sousTitre);
        $em->flush();

        return new JsonResponse(['ok' => true]);
    }

    #[Route('/gestion/{codeGestion}/livre/jour', name: 'livre_jour', requirements: ['codeGestion' => '[a-f0-9]{24}'], methods: ['POST'])]
    public function jour(string $codeGestion, Request $request, EntityManagerInterface $em): JsonResponse
    {
        $voyage = $this->voyage($codeGestion);
        $donnees = $this->donnees($request);

        $jour = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($donnees['jour'] ?? ''));
        if (false === $jour) {
            return new JsonResponse(['ok' => false, 'message' => 'Jour inconnu.'], 400);
        }

        $this->albums->courant($voyage)->setTexte($jour->format('Y-m-d'), $this->nettoyer($donnees['texte'] ?? '', 2000, true));
        $em->flush();

        return new JsonResponse(['ok' => true]);
    }

    /** @return array<int, array{m: string}> adresses des photos proposées comme arrière-plan */
    private function photosFond(Voyage $voyage): array
    {
        $adresses = [];
        foreach ($voyage->getPhotos() as $photo) {
            $adresses[$photo->getId()] = ['m' => $this->generateUrl('photo', ['code' => $voyage->getCode(), 'id' => $photo->getId(), 'taille' => 'm'])];
        }

        return $adresses;
    }

    private function voyage(string $codeGestion): Voyage
    {
        return $this->voyages->findOneBy(['codeGestion' => $codeGestion]) ?? throw $this->createNotFoundException();
    }

    /**
     * @return array<string, mixed>
     */
    private function donnees(Request $request): array
    {
        $donnees = json_decode($request->getContent(), true);

        return is_array($donnees) ? $donnees : [];
    }

    private function nettoyer(mixed $valeur, int $longueur, bool $multiligne = false): string
    {
        $texte = is_string($valeur) ? str_replace("\r", '', $valeur) : '';
        if (!$multiligne) {
            $texte = str_replace("\n", ' ', $texte);
        }

        return mb_substr(trim($texte), 0, $longueur);
    }
}
