<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** robots.txt et sitemap.xml pour les moteurs de recherche. */
class SeoController extends AbstractController
{
    /** Pages publiques à référencer. Tout le reste (voyages, gestion, compte) reste privé. */
    private const PAGES_PUBLIQUES = ['accueil', 'cgv', 'mentions_legales', 'confidentialite'];

    #[Route('/robots.txt', name: 'robots')]
    public function robots(): Response
    {
        $lignes = [
            'User-agent: *',
            'Disallow: /gestion/',
            'Disallow: /v/',
            'Disallow: /mes-voyages',
            'Disallow: /mon-voyage',
            'Disallow: /albums',
            'Disallow: /acheter',
            'Disallow: /creer',
            'Disallow: /nouveau-voyage',
            'Disallow: /essai',
            'Disallow: /connexion',
            'Disallow: /inscription',
            'Disallow: /deconnexion',
            '',
            'Sitemap: '.$this->generateUrl('sitemap', [], UrlGeneratorInterface::ABSOLUTE_URL),
            '',
        ];

        return new Response(implode("\n", $lignes), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    #[Route('/sitemap.xml', name: 'sitemap')]
    public function sitemap(): Response
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach (self::PAGES_PUBLIQUES as $route) {
            $url = $this->generateUrl($route, [], UrlGeneratorInterface::ABSOLUTE_URL);
            $xml .= '  <url><loc>'.htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc></url>'."\n";
        }
        $xml .= '</urlset>'."\n";

        return new Response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
