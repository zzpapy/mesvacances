<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Controller;

use App\Entity\Voyage;
use App\Service\Paiement;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Pages légales : mentions légales, conditions de vente, confidentialité. */
class LegalController extends AbstractController
{
    #[Route('/mentions-legales', name: 'mentions_legales')]
    public function mentions(): Response
    {
        return $this->render('legal/mentions.html.twig');
    }

    #[Route('/conditions-generales-de-vente', name: 'cgv')]
    public function cgv(): Response
    {
        return $this->render('legal/cgv.html.twig', [
            'prix' => intdiv(Paiement::PRIX_CENTIMES, 100),
            'essaiJours' => Voyage::ESSAI_JOURS,
            'essaiPhotos' => Voyage::ESSAI_PHOTOS,
        ]);
    }

    #[Route('/confidentialite', name: 'confidentialite')]
    public function confidentialite(): Response
    {
        return $this->render('legal/confidentialite.html.twig');
    }
}
