<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Controller;

use App\Entity\User;
use App\Form\InscriptionType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;

/** Compte de l'organisateur : connexion, création de compte, déconnexion. */
class SecurityController extends AbstractController
{
    #[Route('/connexion', name: 'connexion')]
    public function connexion(AuthenticationUtils $authentification): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('dernier_voyage');
        }

        return $this->render('security/connexion.html.twig', [
            'dernierEmail' => $authentification->getLastUsername(),
            'erreur' => null !== $authentification->getLastAuthenticationError(),
        ]);
    }

    #[Route('/inscription', name: 'inscription')]
    public function inscription(
        Request $request,
        EntityManagerInterface $em,
        UserRepository $utilisateurs,
        UserPasswordHasherInterface $hasher,
        Security $security,
    ): Response {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('dernier_voyage');
        }

        $form = $this->createForm(InscriptionType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $email = mb_strtolower(trim((string) $form->get('email')->getData()));

            if (null !== $utilisateurs->findOneBy(['email' => $email])) {
                $form->get('email')->addError(new \Symfony\Component\Form\FormError('Un compte existe déjà avec cet e-mail : connecte-toi.'));
            } else {
                $utilisateur = (new User())->setEmail($email);
                $utilisateur->setPassword($hasher->hashPassword($utilisateur, (string) $form->get('motDePasse')->getData()));
                $em->persist($utilisateur);
                $em->flush();

                // Le compte est connecté tout de suite, et reste connecté sur cet appareil.
                $security->login($utilisateur, 'form_login', 'main', [(new RememberMeBadge())->enable()]);

                return $this->redirectToRoute('accueil');
            }
        }

        return $this->render('security/inscription.html.twig', ['form' => $form]);
    }

    /** Géré par le pare-feu : cette méthode n'est jamais exécutée. */
    #[Route('/deconnexion', name: 'deconnexion')]
    public function deconnexion(): never
    {
        throw new \LogicException('La déconnexion est gérée par le pare-feu.');
    }
}
