<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Controller;

use App\Repository\VoyageRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Espace de l'organisateur : la liste de ses voyages et son dernier voyage. */
class MesVoyagesController extends AbstractController
{
    #[Route('/mes-voyages', name: 'mes_voyages')]
    public function liste(VoyageRepository $voyages): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        return $this->render('voyage/mes_voyages.html.twig', [
            'voyages' => $voyages->findBy(['organisateur' => $this->getUser()], ['createdAt' => 'DESC']),
        ]);
    }

    /** Renvoie vers le dernier voyage de l'organisateur connecté, ou vers l'accueil s'il n'en a pas. */
    #[Route('/mon-voyage', name: 'dernier_voyage')]
    public function dernier(VoyageRepository $voyages): Response
    {
        $this->denyAccessUnlessGranted('ROLE_USER');

        $voyage = $voyages->findOneBy(['organisateur' => $this->getUser()], ['createdAt' => 'DESC']);
        if (null === $voyage) {
            return $this->redirectToRoute('accueil');
        }

        return $this->redirectToRoute('gestion', ['codeGestion' => $voyage->getCodeGestion()]);
    }
}
