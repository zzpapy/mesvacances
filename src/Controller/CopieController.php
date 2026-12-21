<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Controller;

use App\Entity\CopieLivre;
use App\Entity\Voyage;
use App\Repository\CopieLivreRepository;
use App\Repository\VoyageRepository;
use App\Service\LivrePdf;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Copies figées du livre : le PDF tel qu'il est au moment de l'enregistrement, conservé sur le serveur.
 */
class CopieController extends AbstractController
{
    public function __construct(
        private readonly VoyageRepository $voyages,
        private readonly CopieLivreRepository $copies,
        private readonly EntityManagerInterface $em,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    #[Route('/gestion/{codeGestion}/livre/copie', name: 'livre_copie', requirements: ['codeGestion' => '[a-f0-9]{24}'], methods: ['POST'])]
    public function enregistrer(string $codeGestion, LivrePdf $livrePdf): JsonResponse
    {
        $voyage = $this->voyage($codeGestion);
        $contenu = $livrePdf->livre($voyage);

        $dossier = $this->dossier($voyage);
        if (!is_dir($dossier) && !mkdir($dossier, 0775, true) && !is_dir($dossier)) {
            return new JsonResponse(['ok' => false, 'message' => "Le dossier des copies n'a pas pu être créé."], 500);
        }

        $fichier = bin2hex(random_bytes(12)).'.pdf';
        if (false === file_put_contents($dossier.'/'.$fichier, $contenu)) {
            return new JsonResponse(['ok' => false, 'message' => "La copie n'a pas pu être écrite."], 500);
        }

        $copie = (new CopieLivre())->setVoyage($voyage)->setFichier($fichier)->setTaille(strlen($contenu));
        $copie->setNom('Copie du '.$copie->getCreatedAt()->format('d/m/Y \à H:i'));
        $this->em->persist($copie);
        $this->em->flush();

        return new JsonResponse(['ok' => true, 'nom' => $copie->getNom()]);
    }

    #[Route('/gestion/{codeGestion}/livre/copie/{id}', name: 'livre_copie_voir', requirements: ['codeGestion' => '[a-f0-9]{24}', 'id' => '\d+'])]
    public function voir(string $codeGestion, int $id): Response
    {
        $voyage = $this->voyage($codeGestion);
        $copie = $this->copie($voyage, $id);
        $chemin = $this->dossier($voyage).'/'.$copie->getFichier();
        if (!is_file($chemin)) {
            throw $this->createNotFoundException();
        }

        $reponse = new BinaryFileResponse($chemin);
        $reponse->headers->set('Content-Type', 'application/pdf');
        $reponse->headers->set('Content-Disposition', 'inline; filename="livre-'.$copie->getCreatedAt()->format('Y-m-d-His').'.pdf"');

        return $reponse;
    }

    #[Route('/gestion/{codeGestion}/livre/copie/{id}/supprimer', name: 'livre_copie_supprimer', requirements: ['codeGestion' => '[a-f0-9]{24}', 'id' => '\d+'], methods: ['POST'])]
    public function supprimer(string $codeGestion, int $id): RedirectResponse
    {
        $voyage = $this->voyage($codeGestion);
        $copie = $this->copie($voyage, $id);

        $chemin = $this->dossier($voyage).'/'.$copie->getFichier();
        if (is_file($chemin)) {
            @unlink($chemin);
        }
        $this->em->remove($copie);
        $this->em->flush();

        return $this->redirectToRoute('livre_choix', ['codeGestion' => $codeGestion]);
    }

    private function dossier(Voyage $voyage): string
    {
        return $this->projectDir.'/var/copies/'.$voyage->getId();
    }

    private function voyage(string $codeGestion): Voyage
    {
        return $this->voyages->findOneBy(['codeGestion' => $codeGestion]) ?? throw $this->createNotFoundException();
    }

    private function copie(Voyage $voyage, int $id): CopieLivre
    {
        $copie = $this->copies->find($id);
        if (null === $copie || $copie->getVoyage()?->getId() !== $voyage->getId()) {
            throw $this->createNotFoundException();
        }

        return $copie;
    }
}
