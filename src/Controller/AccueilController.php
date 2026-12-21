<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Controller;

use App\Entity\User;
use App\Entity\Voyage;
use App\Form\VoyageType;
use App\Repository\VoyageRepository;
use App\Service\CarteStatique;
use App\Service\MailVoyage;
use App\Service\Paiement;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class AccueilController extends AbstractController
{
    /**
     * Page de présentation : on y crée un compte, on s'y connecte, puis on y achète MesVacances.
     * À l'ouverture de l'appli (pas de page du site comme origine), l'organisateur connecté retrouve
     * son dernier voyage ; un invité retrouve le dernier voyage ouvert avec son lien.
     */
    #[Route('/', name: 'accueil')]
    public function accueil(Request $request, Paiement $paiement, VoyageRepository $voyages, EntityManagerInterface $em): Response
    {
        $hoteReferent = parse_url((string) $request->headers->get('Referer', ''), PHP_URL_HOST);
        if ($hoteReferent !== $request->getHost()) {
            if (null !== $this->getUser()) {
                $dernier = $voyages->findOneBy(['organisateur' => $this->getUser()], ['createdAt' => 'DESC']);
                if (null !== $dernier) {
                    return $this->redirectToRoute('gestion', ['codeGestion' => $dernier->getCodeGestion()]);
                }
            } else {
                $code = (string) $request->cookies->get(VoyageController::COOKIE_INVITE, '');
                if (1 === preg_match('/^[a-f0-9]{16}$/', $code) && null !== $voyages->findOneBy(['code' => $code])) {
                    return $this->redirectToRoute('invite', ['code' => $code]);
                }
            }
        }

        return $this->render('accueil.html.twig', [
            'prix' => (int) (Paiement::PRIX_CENTIMES / 100),
            'paiementPret' => $paiement->estConfigure(),
            'achatPret' => null !== $this->achatEnAttente($request, $em),
            'essaiJours' => Voyage::ESSAI_JOURS,
            'essaiPhotos' => Voyage::ESSAI_PHOTOS,
        ]);
    }

    /** Ouvre la page de paiement Stripe. */
    #[Route('/acheter', name: 'acheter', methods: ['POST'])]
    public function acheter(Request $request, Paiement $paiement): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        try {
            $url = $paiement->creerSession(
                $this->generateUrl('creer', [], UrlGeneratorInterface::ABSOLUTE_URL).'?session_id={CHECKOUT_SESSION_ID}',
                $this->generateUrl('accueil', [], UrlGeneratorInterface::ABSOLUTE_URL),
            );
        } catch (\Throwable) {
            $this->addFlash('erreur', 'Le paiement n\'a pas pu être ouvert. Réessaie dans un instant.');

            return $this->redirectToRoute('accueil');
        }

        return $this->redirect($url);
    }

    /**
     * Lien « Nouveau voyage » : ouvre directement le formulaire de création.
     * Formulaire payé si un achat est en attente, sinon formulaire d'essai (le voyage peut passer en version complète ensuite).
     */
    #[Route('/nouveau-voyage', name: 'nouveau_voyage')]
    public function nouveau(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        return $this->redirectToRoute(null !== $this->achatEnAttente($request, $em) ? 'creer' : 'essai');
    }

    /** Formulaire de création d'un voyage, accessible seulement après un paiement. */
    #[Route('/creer', name: 'creer')]
    public function creer(Request $request, EntityManagerInterface $em, Paiement $paiement, CarteStatique $cartes, MailVoyage $mails): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        // Retour de Stripe : le paiement est vérifié auprès de Stripe, puis l'adresse est nettoyée.
        $retour = $request->query->get('session_id');
        if (is_string($retour) && '' !== $retour) {
            $deja = $em->getRepository(Voyage::class)->findOneBy(['stripeSession' => $retour]);
            if (null !== $deja) {
                $this->addFlash('info', 'Ce paiement a déjà servi : voici ton voyage.');

                return $this->redirectToRoute('gestion', ['codeGestion' => $deja->getCodeGestion()]);
            }
            if (!$paiement->estPaye($retour)) {
                $this->addFlash('erreur', 'Le paiement n\'a pas été confirmé.');

                return $this->redirectToRoute('accueil');
            }
            $this->getUser()->setAchatEnAttente($retour);
            $em->flush();

            return $this->redirectToRoute('creer');
        }

        $achat = $this->achatEnAttente($request, $em);
        if (null === $achat) {
            $this->addFlash('erreur', 'Pour créer un voyage, achète d\'abord MesVacances.');

            return $this->redirectToRoute('accueil');
        }

        return $this->formulaire($request, $em, $cartes, $mails, $achat);
    }

    /** Formulaire de création d'un voyage d'essai gratuit (sans paiement). */
    #[Route('/essai', name: 'essai')]
    public function essai(Request $request, EntityManagerInterface $em, CarteStatique $cartes, MailVoyage $mails): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        return $this->formulaire($request, $em, $cartes, $mails, null);
    }

    /** Ouvre la page de paiement pour passer un voyage d'essai en version complète. */
    #[Route('/gestion/{codeGestion}/acheter', name: 'acheter_voyage', requirements: ['codeGestion' => '[a-f0-9]{24}'], methods: ['POST'])]
    public function acheterVoyage(string $codeGestion, Request $request, EntityManagerInterface $em, Paiement $paiement): Response
    {
        $voyage = $this->voyageDeGestion($em, $codeGestion);
        if (!$voyage->isEssai()) {
            return $this->redirectToRoute('gestion', ['codeGestion' => $codeGestion]);
        }

        // Un paiement déjà fait et pas encore utilisé sert tout de suite, sans repayer.
        $achat = $this->achatEnAttente($request, $em);
        if (null !== $achat) {
            $voyage->setEssai(false)->setStripeSession($achat);
            $this->getUser()->setAchatEnAttente(null);
            $em->flush();
            $this->addFlash('info', 'Ton achat a servi : ton voyage est passé en version complète, le livre et les albums sont débloqués.');

            return $this->redirectToRoute('gestion', ['codeGestion' => $codeGestion]);
        }

        try {
            $url = $paiement->creerSession(
                $this->generateUrl('activer', ['codeGestion' => $codeGestion], UrlGeneratorInterface::ABSOLUTE_URL).'?session_id={CHECKOUT_SESSION_ID}',
                $this->generateUrl('gestion', ['codeGestion' => $codeGestion], UrlGeneratorInterface::ABSOLUTE_URL),
            );
        } catch (\Throwable) {
            $this->addFlash('erreur', 'Le paiement n\'a pas pu être ouvert. Réessaie dans un instant.');

            return $this->redirectToRoute('gestion', ['codeGestion' => $codeGestion]);
        }

        return $this->redirect($url);
    }

    /** Retour de Stripe : le paiement est vérifié, puis le voyage d'essai passe en version complète. */
    #[Route('/gestion/{codeGestion}/activer', name: 'activer', requirements: ['codeGestion' => '[a-f0-9]{24}'])]
    public function activer(string $codeGestion, Request $request, EntityManagerInterface $em, Paiement $paiement): Response
    {
        $voyage = $this->voyageDeGestion($em, $codeGestion);
        $retour = $request->query->get('session_id');

        if ($voyage->isEssai() && is_string($retour) && '' !== $retour) {
            if (null !== $em->getRepository(Voyage::class)->findOneBy(['stripeSession' => $retour])) {
                $this->addFlash('erreur', 'Ce paiement a déjà servi pour un autre voyage.');
            } elseif (!$paiement->estPaye($retour)) {
                $this->addFlash('erreur', 'Le paiement n\'a pas été confirmé.');
            } else {
                $voyage->setEssai(false)->setStripeSession($retour);
                $em->flush();
                $this->addFlash('info', 'Merci ! Ton voyage est passé en version complète : le livre et les albums sont débloqués.');
            }
        }

        return $this->redirectToRoute('gestion', ['codeGestion' => $codeGestion]);
    }

    /** Crée le voyage : payé si une session Stripe est fournie, sinon voyage d'essai. */
    private function formulaire(Request $request, EntityManagerInterface $em, CarteStatique $cartes, MailVoyage $mails, ?string $achat): Response
    {
        $essai = null === $achat;

        $voyage = new Voyage();
        $form = $this->createForm(VoyageType::class, $voyage);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $lat = $this->coordonnee($form->get('lieuLat')->getData(), -90, 90);
            $lng = $this->coordonnee($form->get('lieuLng')->getData(), -180, 180);
            if (null !== $lat && null !== $lng) {
                $voyage->setLieuLat($lat)->setLieuLng($lng);
            }

            $voyage->setEssai($essai)->setStripeSession($achat)->setOrganisateur($this->getUser());
            if (!$essai) {
                $this->getUser()->setAchatEnAttente(null);
            }
            $em->persist($voyage);
            $em->flush();

            // La carte de la destination est téléchargée tout de suite ; si elle échoue, le voyage est créé quand même.
            try {
                $cartes->generer($voyage);
            } catch (\Throwable) {
            }

            // L'e-mail des liens est envoyé tout de suite ; s'il échoue, le voyage existe quand même.
            $email = $this->getUser()->getUserIdentifier();
            try {
                $mails->envoyerCreation($voyage, $email);
                $this->addFlash('info', 'Un e-mail avec tes liens vient d\'être envoyé à '.$email.'.');
            } catch (\Throwable) {
                $this->addFlash('erreur', 'Le voyage est créé, mais l\'e-mail n\'a pas pu être envoyé. Garde bien cette page.');
            }

            return $this->redirectToRoute('gestion', ['codeGestion' => $voyage->getCodeGestion()]);
        }

        return $this->render('creer.html.twig', [
            'form' => $form,
            'essai' => $essai,
            'essaiJours' => Voyage::ESSAI_JOURS,
            'essaiPhotos' => Voyage::ESSAI_PHOTOS,
        ]);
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

    /**
     * Paiement confirmé et pas encore utilisé, rattaché au compte. Un achat resté dans la session
     * du navigateur (ancien fonctionnement) est rattaché au compte au passage.
     */
    private function achatEnAttente(Request $request, EntityManagerInterface $em): ?string
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return null;
        }

        $session = $request->getSession();
        $ancien = $session->get('achat');
        if (is_string($ancien) && '' !== $ancien) {
            if (null === $user->getAchatEnAttente() && null === $em->getRepository(Voyage::class)->findOneBy(['stripeSession' => $ancien])) {
                $user->setAchatEnAttente($ancien);
                $em->flush();
            }
            $session->remove('achat');
        }

        $achat = $user->getAchatEnAttente();

        return is_string($achat) && '' !== $achat ? $achat : null;
    }

    private function voyageDeGestion(EntityManagerInterface $em, string $codeGestion): Voyage
    {
        return $em->getRepository(Voyage::class)->findOneBy(['codeGestion' => $codeGestion]) ?? throw $this->createNotFoundException();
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
