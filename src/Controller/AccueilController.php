<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Controller;

use App\Entity\Voyage;
use App\Form\VoyageType;
use App\Service\CarteStatique;
use App\Service\MailVoyage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class AccueilController extends AbstractController
{
    #[Route('/', name: 'accueil')]
    public function accueil(Request $request, EntityManagerInterface $em, CarteStatique $cartes, MailVoyage $mails): Response
    {
        $voyage = new Voyage();
        $form = $this->createForm(VoyageType::class, $voyage);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $lat = $this->coordonnee($form->get('lieuLat')->getData(), -90, 90);
            $lng = $this->coordonnee($form->get('lieuLng')->getData(), -180, 180);
            if (null !== $lat && null !== $lng) {
                $voyage->setLieuLat($lat)->setLieuLng($lng);
            }

            $em->persist($voyage);
            $em->flush();

            // La carte de la destination est téléchargée tout de suite ; si elle échoue, le voyage est créé quand même.
            try {
                $cartes->generer($voyage);
            } catch (\Throwable) {
            }

            // L'e-mail des liens est envoyé tout de suite ; s'il échoue, le voyage existe quand même.
            $email = (string) $form->get('email')->getData();
            try {
                $mails->envoyerCreation($voyage, $email);
                $this->addFlash('info', 'Un e-mail avec tes liens vient d\'être envoyé à '.$email.'.');
            } catch (\Throwable) {
                $this->addFlash('erreur', 'Le voyage est créé, mais l\'e-mail n\'a pas pu être envoyé. Garde bien cette page.');
            }

            return $this->redirectToRoute('gestion', ['codeGestion' => $voyage->getCodeGestion()]);
        }

        return $this->render('accueil.html.twig', ['form' => $form]);
    }

    #[Route('/manifest.webmanifest', name: 'manifest')]
    public function manifest(Request $request): JsonResponse
    {
        $base = $request->getBasePath();

        $reponse = new JsonResponse([
            'name' => 'MesVacances',
            'short_name' => 'MesVacances',
            'description' => 'Les photos de vos vacances, jour après jour, pour en faire un livre souvenir.',
            'lang' => 'fr',
            'start_url' => $base.'/',
            'scope' => $base.'/',
            'display' => 'standalone',
            'orientation' => 'portrait',
            'background_color' => '#fff8ee',
            'theme_color' => '#0e7c86',
            'icons' => [
                ['src' => $base.'/icon.svg', 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any'],
            ],
        ]);
        $reponse->headers->set('Content-Type', 'application/manifest+json');

        return $reponse;
    }

    private function coordonnee(mixed $valeur, float $min, float $max): ?float
    {
        if (!is_string($valeur) || !is_numeric($valeur)) {
            return null;
        }
        $nombre = (float) $valeur;

        return ($nombre >= $min && $nombre <= $max) ? $nombre : null;
    }
}
