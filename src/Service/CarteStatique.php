<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Service;

use App\Entity\Voyage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Fabrique une image de carte centrée sur la destination du voyage, à partir des tuiles
 * OpenStreetMap, et la range dans var/cartes/<id du voyage>-z<zoom>.png pour la couverture du livre.
 */
final class CarteStatique
{
    private const ZOOM = 12;
    private const TAILLE = 1280;
    private const TUILE = 256;

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    public function chemin(Voyage $voyage): string
    {
        return $this->projectDir.'/var/cartes/'.$voyage->getId().'-z'.self::ZOOM.'.png';
    }

    public function existe(Voyage $voyage): bool
    {
        return is_file($this->chemin($voyage));
    }

    /**
     * @return bool true si la carte a pu être créée
     */
    public function generer(Voyage $voyage): bool
    {
        $lat = $voyage->getLieuLat();
        $lng = $voyage->getLieuLng();
        if (null === $lat || null === $lng || !function_exists('imagecreatetruecolor')) {
            return false;
        }

        $chemin = $this->chemin($voyage);
        $dossier = dirname($chemin);
        if (!is_dir($dossier) && !mkdir($dossier, 0775, true) && !is_dir($dossier)) {
            return false;
        }

        $n = 2 ** self::ZOOM;
        $centreX = ($lng + 180) / 360 * $n * self::TUILE;
        $radians = deg2rad($lat);
        $centreY = (1 - log(tan($radians) + 1 / cos($radians)) / M_PI) / 2 * $n * self::TUILE;
        $x0 = $centreX - self::TAILLE / 2;
        $y0 = $centreY - self::TAILLE / 2;

        $image = imagecreatetruecolor(self::TAILLE, self::TAILLE);
        imagefill($image, 0, 0, imagecolorallocate($image, 226, 226, 226));

        $contexte = stream_context_create(['http' => [
            'timeout' => 4,
            'header' => "User-Agent: MesVacances/1.0 (pace.gregory@orange.fr)\r\n",
        ]]);

        $recues = 0;
        $echecs = 0;
        $debutX = (int) floor($x0 / self::TUILE);
        $finX = (int) floor(($x0 + self::TAILLE - 1) / self::TUILE);
        $debutY = (int) floor($y0 / self::TUILE);
        $finY = (int) floor(($y0 + self::TAILLE - 1) / self::TUILE);

        for ($tx = $debutX; $tx <= $finX; ++$tx) {
            for ($ty = $debutY; $ty <= $finY; ++$ty) {
                if ($tx < 0 || $tx >= $n || $ty < 0 || $ty >= $n) {
                    continue;
                }
                $donnees = @file_get_contents(sprintf('https://tile.openstreetmap.org/%d/%d/%d.png', self::ZOOM, $tx, $ty), false, $contexte);
                $tuile = false === $donnees ? false : @imagecreatefromstring($donnees);
                if (false === $tuile) {
                    if (++$echecs >= 3) {
                        break 2;
                    }
                    continue;
                }
                imagecopy($image, $tuile, (int) round($tx * self::TUILE - $x0), (int) round($ty * self::TUILE - $y0), 0, 0, self::TUILE, self::TUILE);
                ++$recues;
            }
        }

        if (0 === $recues) {
            return false;
        }

        // Repère au centre.
        $milieu = self::TAILLE / 2;
        imagefilledellipse($image, $milieu, $milieu, 60, 60, imagecolorallocate($image, 255, 255, 255));
        imagefilledellipse($image, $milieu, $milieu, 42, 42, imagecolorallocate($image, 255, 122, 89));

        // Mention obligatoire des données OpenStreetMap.
        $texte = '(c) OpenStreetMap contributors';
        $largeur = imagefontwidth(3) * strlen($texte) + 10;
        $hauteur = imagefontheight(3) + 6;
        imagefilledrectangle($image, self::TAILLE - $largeur, self::TAILLE - $hauteur, self::TAILLE, self::TAILLE, imagecolorallocate($image, 255, 255, 255));
        imagestring($image, 3, self::TAILLE - $largeur + 5, self::TAILLE - $hauteur + 3, $texte, imagecolorallocate($image, 60, 60, 60));

        return imagepng($image, $chemin);
    }
}
