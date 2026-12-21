<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Service;

use App\Entity\Photo;

/**
 * Arrière-plans des pages du livre : une couleur unie, un motif (dégradé, points, rayures, carreaux)
 * ou une photo du voyage adoucie. Un fond est un tableau :
 *   {type: 'couleur', valeur: '#rrggbb'} | {type: 'motif', valeur: <clé de MOTIFS>} | {type: 'photo', photo: <id>},
 * auquel s'ajoute facultativement motif: <clé d'un motif de points, rayures ou carreaux> posé par-dessus le fond.
 * Le même fond est dessiné par l'éditeur (CSS, d'après les mêmes définitions) et par le PDF (GD).
 */
final class Fonds
{
    /** Voile blanc posé sur une photo de fond, pour que les textes restent lisibles. */
    public const VOILE_PHOTO = 0.62;

    /** Définitions des motifs, partagées avec le JavaScript : genre, couleur de base c1 et couleur du dessin c2. */
    public const MOTIFS = [
        'degrade-ciel' => ['libelle' => 'Dégradé ciel', 'genre' => 'degrade', 'c1' => '#ffffff', 'c2' => '#bfe6ee'],
        'degrade-coucher' => ['libelle' => 'Dégradé coucher de soleil', 'genre' => 'degrade', 'c1' => '#ffe9cc', 'c2' => '#f7a8a0'],
        'degrade-nuit' => ['libelle' => 'Dégradé nuit', 'genre' => 'degrade', 'c1' => '#2b3a55', 'c2' => '#0e1a2b'],
        'points' => ['libelle' => 'Points', 'genre' => 'points', 'c1' => '#fff8ee', 'c2' => '#d9b878'],
        'rayures' => ['libelle' => 'Rayures', 'genre' => 'rayures', 'c1' => '#ffffff', 'c2' => '#b5dbe3'],
        'carreaux' => ['libelle' => 'Carreaux', 'genre' => 'carreaux', 'c1' => '#ffffff', 'c2' => '#93bcc9'],
    ];

    /** Couleurs proposées d'office (la couleur libre reste possible). */
    public const COULEURS = [
        '#ffffff' => 'Blanc',
        '#fff8ee' => 'Crème',
        '#dff1f5' => 'Ciel',
        '#e2f3e6' => 'Menthe',
        '#fde4e4' => 'Rose',
        '#f3e6cc' => 'Sable',
        '#1d2b2e' => 'Nuit',
    ];

    /**
     * Définitions envoyées au JavaScript pour dessiner les mêmes fonds à l'écran.
     *
     * @return array{motifs: array<string, array<string, string>>, couleurs: array<string, string>, voile: float}
     */
    public static function configuration(): array
    {
        return ['motifs' => self::MOTIFS, 'couleurs' => self::COULEURS, 'voile' => self::VOILE_PHOTO];
    }

    /**
     * Valide un fond reçu du navigateur ; renvoie null si le fond est vide ou invalide.
     *
     * @param array<int, int|string> $idsPhotos identifiants des photos du voyage
     *
     * @return array<string, mixed>|null
     */
    public function nettoyer(mixed $fond, array $idsPhotos): ?array
    {
        $base = $this->nettoyerBase($fond, $idsPhotos);
        if (null === $base) {
            return null;
        }
        $motif = is_array($fond) ? ($fond['motif'] ?? null) : null;
        if (is_string($motif) && isset(self::MOTIFS[$motif]) && 'degrade' !== self::MOTIFS[$motif]['genre']) {
            $base['motif'] = $motif;
        }

        return $base;
    }

    /**
     * @param array<int, int|string> $idsPhotos
     *
     * @return array<string, mixed>|null
     */
    private function nettoyerBase(mixed $fond, array $idsPhotos): ?array
    {
        if (!is_array($fond)) {
            return null;
        }
        $type = $fond['type'] ?? null;

        if ('couleur' === $type && is_string($fond['valeur'] ?? null) && 1 === preg_match('/^#[0-9a-fA-F]{6}$/', $fond['valeur'])) {
            return ['type' => 'couleur', 'valeur' => strtolower($fond['valeur'])];
        }
        if ('motif' === $type && is_string($fond['valeur'] ?? null) && isset(self::MOTIFS[$fond['valeur']])) {
            return ['type' => 'motif', 'valeur' => $fond['valeur']];
        }
        if ('photo' === $type && is_numeric($fond['photo'] ?? null) && in_array((int) $fond['photo'], array_map('intval', $idsPhotos), true)) {
            return ['type' => 'photo', 'photo' => (int) $fond['photo']];
        }

        return null;
    }

    /**
     * Dessine le fond sur toute l'image carrée $feuille de $cote pixels.
     *
     * @param array<string, mixed>|null    $fond
     * @param array<int, Photo>            $photos  photos du voyage, par identifiant
     * @param callable(Photo): ?\GdImage   $ouvrir  charge une photo (redressée) ou null
     */
    public function dessiner(\GdImage $feuille, ?array $fond, int $cote, array $photos, callable $ouvrir): void
    {
        imagealphablending($feuille, true);
        $blanc = imagecolorallocate($feuille, 255, 255, 255);
        imagefilledrectangle($feuille, 0, 0, $cote - 1, $cote - 1, $blanc);
        if (null === $fond) {
            return;
        }

        switch ($fond['type'] ?? null) {
            case 'couleur':
                [$r, $g, $b] = $this->rvb((string) $fond['valeur']);
                imagefilledrectangle($feuille, 0, 0, $cote - 1, $cote - 1, imagecolorallocate($feuille, $r, $g, $b));
                break;

            case 'motif':
                $this->motif($feuille, self::MOTIFS[$fond['valeur']] ?? null, $cote);
                break;

            case 'photo':
                $photo = $photos[(int) ($fond['photo'] ?? 0)] ?? null;
                $source = null !== $photo ? $ouvrir($photo) : null;
                if (null !== $source) {
                    $this->photo($feuille, $source, $cote);
                }
                break;
        }

        // Motif posé par-dessus le fond : seul le dessin est tracé, avec sa couleur.
        $surimpression = isset($fond['motif']) ? (self::MOTIFS[$fond['motif']] ?? null) : null;
        if (null !== $surimpression && 'degrade' !== $surimpression['genre']) {
            $this->motif($feuille, $surimpression, $cote, true);
        }
    }

    /** JPEG (data URI) du fond pour les pages du PDF « automatique » ; null si le fond est blanc. */
    public function imageDonnees(?array $fond, array $photos, callable $ouvrir, int $cote = 1240): ?string
    {
        if (null === $fond) {
            return null;
        }
        $image = imagecreatetruecolor($cote, $cote);
        $this->dessiner($image, $fond, $cote, $photos, $ouvrir);
        ob_start();
        imagejpeg($image, null, 85);
        $jpeg = (string) ob_get_clean();

        return '' === $jpeg ? null : 'data:image/jpeg;base64,'.base64_encode($jpeg);
    }

    /** @param array<string, string>|null $motif */
    private function motif(\GdImage $feuille, ?array $motif, int $cote, bool $surimpression = false): void
    {
        if (null === $motif) {
            return;
        }
        [$r1, $g1, $b1] = $this->rvb($motif['c1']);
        [$r2, $g2, $b2] = $this->rvb($motif['c2']);
        $c1 = imagecolorallocate($feuille, $r1, $g1, $b1);
        $c2 = imagecolorallocate($feuille, $r2, $g2, $b2);
        if (!$surimpression) {
            imagefilledrectangle($feuille, 0, 0, $cote - 1, $cote - 1, $c1);
        }

        switch ($motif['genre']) {
            case 'degrade':
                for ($y = 0; $y < $cote; ++$y) {
                    $t = $y / ($cote - 1);
                    $ligne = imagecolorallocate(
                        $feuille,
                        (int) round($r1 + ($r2 - $r1) * $t),
                        (int) round($g1 + ($g2 - $g1) * $t),
                        (int) round($b1 + ($b2 - $b1) * $t),
                    );
                    imageline($feuille, 0, $y, $cote - 1, $y, $ligne);
                }
                break;

            case 'points':
                // Une case = 4 % de la page ; un point de rayon 18 % de la case, au centre.
                $case = $cote * 0.04;
                $rayon = $case * 0.18;
                for ($ligne = 0; $ligne < 25; ++$ligne) {
                    for ($colonne = 0; $colonne < 25; ++$colonne) {
                        $x = (int) round(($colonne + 0.5) * $case);
                        $y = (int) round(($ligne + 0.5) * $case);
                        imagefilledellipse($feuille, $x, $y, (int) round($rayon * 2), (int) round($rayon * 2), $c2);
                    }
                }
                break;

            case 'rayures':
                // Une bande = 6 % de la hauteur ; sa moitié basse prend la couleur du dessin.
                $bande = $cote * 0.06;
                for ($i = 0; $i * $bande < $cote; ++$i) {
                    $haut = (int) round(($i + 0.5) * $bande);
                    $bas = (int) round(($i + 1) * $bande) - 1;
                    imagefilledrectangle($feuille, 0, $haut, $cote - 1, min($bas, $cote - 1), $c2);
                }
                break;

            case 'carreaux':
                // Une case = 5 % de la page ; le trait occupe 4 % de la case.
                $case = $cote * 0.05;
                $trait = max(1, (int) round($case * 0.04));
                for ($i = 0; $i * $case < $cote; ++$i) {
                    $pos = (int) round($i * $case);
                    imagefilledrectangle($feuille, 0, $pos, $cote - 1, $pos + $trait - 1, $c2);
                    imagefilledrectangle($feuille, $pos, 0, $pos + $trait - 1, $cote - 1, $c2);
                }
                break;
        }
    }

    private function photo(\GdImage $feuille, \GdImage $source, int $cote): void
    {
        $l = imagesx($source);
        $h = imagesy($source);
        $echelle = max($cote / $l, $cote / $h);
        $lw = (int) ceil($l * $echelle);
        $lh = (int) ceil($h * $echelle);

        $couche = imagecreatetruecolor($cote, $cote);
        imagecopyresampled($couche, $source, (int) round(($cote - $lw) / 2), (int) round(($cote - $lh) / 2), 0, 0, $lw, $lh, $l, $h);
        imagecopy($feuille, $couche, 0, 0, 0, 0, $cote, $cote);

        // Voile blanc : l'image reste visible mais ne gêne pas la lecture.
        imagealphablending($feuille, true);
        $alpha = (int) round(127 * (1 - self::VOILE_PHOTO));
        imagefilledrectangle($feuille, 0, 0, $cote - 1, $cote - 1, imagecolorallocatealpha($feuille, 255, 255, 255, $alpha));
    }

    /** @return array{int, int, int} */
    private function rvb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }
}
