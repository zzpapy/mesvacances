<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Service;

use App\Entity\Voyage;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;

/**
 * Envoie à l'organisateur, à la création du voyage, son lien de gestion,
 * le lien à partager aux voyageurs et le QR code du voyage.
 */
class MailVoyage
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly UrlGeneratorInterface $urls,
        private readonly Environment $twig,
        #[Autowire('%env(MAIL_EXPEDITEUR)%')]
        private readonly string $expediteur,
    ) {
    }

    public function envoyerCreation(Voyage $voyage, string $destinataire): void
    {
        $urlGestion = $this->urls->generate('gestion', ['codeGestion' => $voyage->getCodeGestion()], UrlGeneratorInterface::ABSOLUTE_URL);
        $urlInvite = $this->urls->generate('invite', ['code' => $voyage->getCode()], UrlGeneratorInterface::ABSOLUTE_URL);

        $qr = (new Builder(writer: new PngWriter(), data: $urlInvite, size: 300, margin: 10))->build();

        $variables = ['voyage' => $voyage, 'urlGestion' => $urlGestion, 'urlInvite' => $urlInvite];

        $mail = (new Email())
            ->from(new Address($this->expediteur, 'MesVacances'))
            ->to($destinataire)
            ->subject('Ton voyage « '.$voyage->getNom().' » est créé')
            ->text($this->twig->render('mail/creation.txt.twig', $variables))
            ->html($this->twig->render('mail/creation.html.twig', $variables))
            ->embed($qr->getString(), 'qr', 'image/png');

        $this->mailer->send($mail);
    }
}
