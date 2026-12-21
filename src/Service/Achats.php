<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Service;

use App\Entity\User;
use App\Entity\Voyage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Achat de MesVacances : il est enregistré sur le compte de l'organisateur (pas dans le navigateur).
 * Un compte qui a payé a tous ses voyages en version complète, sur tous ses appareils.
 */
class Achats
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RequestStack $requests,
    ) {
    }

    /** Ce compte a-t-il payé ? */
    public function estAchete(?UserInterface $user): bool
    {
        if (!$user instanceof User) {
            return false;
        }

        $reference = $user->getAchatEnAttente();
        if (is_string($reference) && '' !== $reference) {
            return true;
        }

        // Ancien fonctionnement : un paiement resté seulement dans la session du navigateur.
        $session = $this->requests->getCurrentRequest()?->getSession();
        $ancien = $session?->get('achat');
        if (is_string($ancien) && '' !== $ancien) {
            $this->marquerPaye($user, $ancien);
            $session->remove('achat');

            return true;
        }

        // Ancien fonctionnement : un voyage déjà créé avec un paiement.
        $paye = $this->em->getRepository(Voyage::class)->findOneBy(['organisateur' => $user, 'essai' => false]);
        if (null !== $paye) {
            $this->marquerPaye($user, $paye->getStripeSession() ?? 'voyage-paye');

            return true;
        }

        return false;
    }

    /** Enregistre le paiement sur le compte et passe en version complète tous ses voyages d'essai. */
    public function marquerPaye(User $user, string $reference): void
    {
        $user->setAchatEnAttente($reference);
        foreach ($this->em->getRepository(Voyage::class)->findBy(['organisateur' => $user, 'essai' => true]) as $voyage) {
            $voyage->setEssai(false);
        }
        $this->em->flush();
    }
}
