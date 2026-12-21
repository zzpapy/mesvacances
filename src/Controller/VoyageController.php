<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Controller;

use App\Entity\Voyage;
use App\Repository\PhotoRepository;
use App\Repository\VoyageRepository;
use App\Service\CarteStatique;
use App\Service\JoursVoyage;
use App\Service\Paiement;
use App\Service\PhotoStockage;
use Doctrine\ORM\EntityManagerInterface;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\SvgWriter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class VoyageController extends AbstractController
{
    public const COOKIE_GESTION = 'mv_gestion';
    public const COOKIE_INVITE = 'mv_invite';

    public function __construct(
        private readonly VoyageRepository $voyages,
        #[Autowire('%kernel.debug%')]
        private readonly bool $debug,
    ) {
    }

    #[Route('/gestion/{codeGestion}', name: 'gestion', requirements: ['codeGestion' => '[a-f0-9]{24}'])]
    public function gestion(string $codeGestion, JoursVoyage $jours, CarteStatique $cartes): Response
    {
        $voyage = $this->voyageDeGestion($codeGestion);
        $liste = $jours->construire($voyage);

        // Carte de la destination : si elle n'a pas pu être téléchargée à la création, on réessaie ici.
        if (null !== $voyage->getLieuLat() && !$cartes->existe($voyage)) {
            try {
                $cartes->generer($voyage);
            } catch (\Throwable) {
            }
        }

        $reponse = $this->render('voyage/gestion.html.twig', [
            'voyage' => $voyage,
            'jours' => $liste,
            'points' => $jours->lieux($liste),
            'sansLieu' => $jours->sansLieu($liste),
            'carteStatique' => $cartes->existe($voyage),
            'urlInvite' => $this->generateUrl('invite', ['code' => $voyage->getCode()], UrlGeneratorInterface::ABSOLUTE_URL),
            'urlGestion' => $this->generateUrl('gestion', ['codeGestion' => $voyage->getCodeGestion()], UrlGeneratorInterface::ABSOLUTE_URL),
            'prix' => (int) (Paiement::PRIX_CENTIMES / 100),
            'essaiPhotos' => Voyage::ESSAI_PHOTOS,
        ]);
        $reponse->headers->setCookie($this->cookie(self::COOKIE_GESTION, $voyage->getCodeGestion()));

        return $reponse;
    }

    #[Route('/v/{code}', name: 'invite', requirements: ['code' => '[a-f0-9]{16}'])]
    public function invite(string $code, JoursVoyage $jours): Response
    {
        $voyage = $this->voyageDuLien($code);
        $liste = $jours->construire($voyage);

        $reponse = $this->render('voyage/invite.html.twig', [
            'voyage' => $voyage,
            'jours' => $liste,
            'points' => $jours->lieux($liste),
            'sansLieu' => $jours->sansLieu($liste),
        ]);
        $reponse->headers->setCookie($this->cookie(self::COOKIE_INVITE, $voyage->getCode()));

        return $reponse;
    }

    #[Route('/v/{code}/envoi', name: 'envoi', requirements: ['code' => '[a-f0-9]{16}'], methods: ['POST'])]
    public function envoi(string $code, Request $request, EntityManagerInterface $em, PhotoStockage $stockage): JsonResponse
    {
        $voyage = $this->voyageDuLien($code);

        // Essai gratuit : 7 jours et 15 photos au maximum.
        if ($voyage->essaiTermine()) {
            return new JsonResponse(['ok' => false, 'message' => "L'essai gratuit de ce voyage est terminé : l'organisateur doit passer à la version complète pour ajouter des photos."], 403);
        }
        if ($voyage->isEssai() && $voyage->essaiPhotosRestantes() <= 0) {
            return new JsonResponse(['ok' => false, 'message' => "La limite de ".Voyage::ESSAI_PHOTOS." photos de l'essai gratuit est atteinte."], 403);
        }

        $fichier = $request->files->get('photo');
        if (!$fichier instanceof UploadedFile || !$fichier->isValid()) {
            return new JsonResponse(['ok' => false, 'message' => "La photo n'a pas pu être envoyée (fichier trop lourd ?)."], 400);
        }

        $auteur = trim((string) $request->request->get('auteur', ''));
        $auteur = '' === $auteur ? null : mb_substr($auteur, 0, 60);

        $dateLocale = (string) $request->request->get('date', '');
        $latitude = $this->nombre($request->request->get('lat'));
        $longitude = $this->nombre($request->request->get('lng'));

        try {
            $photo = $stockage->enregistrer($voyage, $fichier, $auteur, '' === $dateLocale ? null : $dateLocale, $latitude, $longitude);
            $em->persist($photo);
            $em->flush();
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['ok' => false, 'message' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            // En local, on affiche la vraie erreur ; en ligne, un message simple.
            $message = $this->debug
                ? get_class($e).' : '.$e->getMessage().' ('.basename($e->getFile()).':'.$e->getLine().')'
                : "L'envoi a échoué, réessaie dans un instant.";

            return new JsonResponse(['ok' => false, 'message' => $message], 500);
        }

        return new JsonResponse(['ok' => true, 'id' => $photo->getId()]);
    }

    #[Route('/v/{code}/photo/{id}/{taille}', name: 'photo', requirements: ['code' => '[a-f0-9]{16}', 'id' => '\d+', 'taille' => 'm|o'])]
    public function photo(string $code, int $id, string $taille, PhotoRepository $photos, PhotoStockage $stockage): Response
    {
        $voyage = $this->voyageDuLien($code);
        $photo = $photos->find($id);
        if (null === $photo || $photo->getVoyage()?->getId() !== $voyage->getId()) {
            throw $this->createNotFoundException();
        }

        $chemin = $stockage->chemin($photo, $taille);
        if (!is_file($chemin)) {
            throw $this->createNotFoundException();
        }

        $reponse = new BinaryFileResponse($chemin);
        $reponse->headers->set('Cache-Control', 'private, max-age=86400');

        return $reponse;
    }

    #[Route('/v/{code}/qr.svg', name: 'qr', requirements: ['code' => '[a-f0-9]{16}'])]
    public function qr(string $code): Response
    {
        $voyage = $this->voyageDuLien($code);
        $url = $this->generateUrl('invite', ['code' => $voyage->getCode()], UrlGeneratorInterface::ABSOLUTE_URL);

        $resultat = (new Builder(writer: new SvgWriter(), data: $url, size: 300, margin: 10))->build();

        return new Response($resultat->getString(), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, no-cache',
        ]);
    }

    #[Route('/v/{code}/carte.png', name: 'carte_couverture', requirements: ['code' => '[a-f0-9]{16}'])]
    public function carteCouverture(string $code, CarteStatique $cartes): Response
    {
        $voyage = $this->voyageDuLien($code);
        if (!$cartes->existe($voyage)) {
            throw $this->createNotFoundException();
        }

        $reponse = new BinaryFileResponse($cartes->chemin($voyage));
        $reponse->headers->set('Cache-Control', 'private, max-age=3600');

        return $reponse;
    }

    #[Route('/gestion/{codeGestion}/photo/{id}/supprimer', name: 'photo_supprimer', requirements: ['codeGestion' => '[a-f0-9]{24}', 'id' => '\d+'], methods: ['POST'])]
    public function supprimer(string $codeGestion, int $id, PhotoRepository $photos, EntityManagerInterface $em, PhotoStockage $stockage): Response
    {
        $voyage = $this->voyageDeGestion($codeGestion);
        $photo = $photos->find($id);
        if (null === $photo || $photo->getVoyage()?->getId() !== $voyage->getId()) {
            throw $this->createNotFoundException();
        }

        $stockage->supprimerFichiers($photo);
        $em->remove($photo);
        $em->flush();

        return $this->redirectToRoute('gestion', ['codeGestion' => $codeGestion]);
    }

    /** Cookie d'un an qui rappelle à cet appareil le dernier voyage ouvert. */
    private function cookie(string $nom, string $valeur): Cookie
    {
        return Cookie::create($nom, $valeur, new \DateTimeImmutable('+1 year'), '/', null, null, true, false, Cookie::SAMESITE_LAX);
    }

    private function voyageDeGestion(string $codeGestion): Voyage
    {
        return $this->voyages->findOneBy(['codeGestion' => $codeGestion]) ?? throw $this->createNotFoundException();
    }

    private function voyageDuLien(string $code): Voyage
    {
        return $this->voyages->findOneBy(['code' => $code]) ?? throw $this->createNotFoundException();
    }

    private function nombre(mixed $valeur): ?float
    {
        return is_numeric($valeur) ? (float) $valeur : null;
    }
}
