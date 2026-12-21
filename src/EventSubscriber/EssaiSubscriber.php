<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\EventSubscriber;

use App\Repository\VoyageRepository;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Un voyage d'essai n'a ni livre, ni éditeur de pages, ni albums : tout ce qui touche à ces pages
 * est refusé et renvoyé vers la page de gestion du voyage.
 */
class EssaiSubscriber
{
    /** Routes en formulaire classique : on redirige même en POST. */
    private const FORMULAIRES = ['album_renommer', 'album_supprimer'];

    public function __construct(
        private readonly VoyageRepository $voyages,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    #[AsEventListener(event: KernelEvents::REQUEST)]
    public function __invoke(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $requete = $event->getRequest();
        $route = (string) $requete->attributes->get('_route', '');
        $code = $requete->attributes->get('codeGestion');
        if (!is_string($code) || !preg_match('/^(livre|canevas|album)/', $route)) {
            return;
        }

        $voyage = $this->voyages->findOneBy(['codeGestion' => $code]);
        if (null === $voyage || !$voyage->isEssai()) {
            return;
        }

        $message = 'Le livre et les albums sont réservés à la version complète de MesVacances.';

        if ($requete->isMethod('POST') && !in_array($route, self::FORMULAIRES, true)) {
            $event->setResponse(new JsonResponse(['ok' => false, 'message' => $message], 403));

            return;
        }

        if ($requete->hasSession()) {
            $requete->getSession()->getFlashBag()->add('erreur', $message);
        }
        $event->setResponse(new RedirectResponse($this->urls->generate('gestion', ['codeGestion' => $code])));
    }
}
