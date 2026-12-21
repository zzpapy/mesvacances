<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Zones de texte posées sur une page du canevas : validation des données reçues du navigateur
 * et dessin dans l'image de la page (polices embarquées dans assets/polices, comme sur l'écran).
 *
 * Une zone : {x, y, w, h} en % de la page, rot en degrés (sens des aiguilles d'une montre), taille en % de la
 * largeur de la page, police, gras, italique, couleur, ombre, align, courbe (−100..100, 0 = droit), texte.
 */
final class TextesCanevas
{
    public const MAX_TEXTES = 30;
    public const MAX_CARACTERES = 2000;
    public const INTERLIGNE = 1.25;
    /** Inclinaison de l'italique simulé (comme les navigateurs). */
    private const PENTE_ITALIQUE = 0.25;

    /**
     * Polices proposées. asc / desc : hauteurs au-dessus et au-dessous de la ligne de base, en fraction du corps
     * (métriques de la police, pour poser la ligne de base comme le fait le navigateur).
     */
    public const POLICES = [
        'sans' => ['libelle' => 'Sans-serif', 'css' => "'Liberation Sans', Arial, sans-serif", 'fichier' => 'LiberationSans', 'asc' => 0.9053, 'desc' => 0.2119],
        'serif' => ['libelle' => 'Élégante', 'css' => "'Cardo', Georgia, serif", 'fichier' => 'Cardo', 'asc' => 0.9902, 'desc' => 0.3638],
        'manuscrit' => ['libelle' => 'Manuscrite', 'css' => "'Comic Relief', 'Comic Sans MS', cursive", 'fichier' => 'ComicRelief', 'asc' => 1.0547, 'desc' => 0.3403],
    ];

    public const ALIGNEMENTS = ['left', 'center', 'right'];

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /**
     * @param mixed $textes données brutes
     *
     * @return list<array<string, mixed>>
     */
    public function nettoyer(mixed $textes): array
    {
        if (!is_array($textes)) {
            return [];
        }

        $propres = [];
        foreach (array_slice($textes, 0, self::MAX_TEXTES) as $t) {
            if (!is_array($t)) {
                continue;
            }
            $texte = is_string($t['texte'] ?? null) ? str_replace("\r", '', $t['texte']) : '';
            $texte = mb_substr($texte, 0, self::MAX_CARACTERES);
            $x = $this->nombre($t['x'] ?? null, -100, 100);
            $y = $this->nombre($t['y'] ?? null, -100, 100);
            $w = $this->nombre($t['w'] ?? null, 5, 100);
            $h = $this->nombre($t['h'] ?? null, 1, 100);
            if (null === $x || null === $y || null === $w || null === $h) {
                continue;
            }
            $rot = $this->nombre($t['rot'] ?? 0, -360, 360) ?? 0.0;
            while ($rot > 180) {
                $rot -= 360;
            }
            while ($rot < -180) {
                $rot += 360;
            }
            $police = is_string($t['police'] ?? null) && isset(self::POLICES[$t['police']]) ? $t['police'] : 'sans';
            $couleur = is_string($t['couleur'] ?? null) && 1 === preg_match('/^#[0-9a-fA-F]{6}$/', $t['couleur']) ? strtolower($t['couleur']) : '#1d2b2e';
            $align = is_string($t['align'] ?? null) && in_array($t['align'], self::ALIGNEMENTS, true) ? $t['align'] : 'left';

            $propres[] = [
                'x' => round($x, 2),
                'y' => round($y, 2),
                'w' => round($w, 2),
                'h' => round($h, 2),
                'rot' => round($rot, 1),
                'taille' => round($this->nombre($t['taille'] ?? null, 1, 30) ?? 5.0, 2),
                'police' => $police,
                'gras' => !empty($t['gras']),
                'italique' => !empty($t['italique']),
                'couleur' => $couleur,
                'ombre' => !empty($t['ombre']),
                'align' => $align,
                'courbe' => (int) round($this->nombre($t['courbe'] ?? 0, -100, 100) ?? 0.0),
                'texte' => $texte,
            ];
        }

        return $propres;
    }

    /**
     * Dessine les zones de texte sur la feuille carrée de $cote pixels.
     *
     * @param list<array<string, mixed>> $textes
     */
    public function dessiner(\GdImage $feuille, array $textes, int $cote): void
    {
        foreach ($textes as $t) {
            if ('' === trim((string) ($t['texte'] ?? ''))) {
                continue;
            }
            $this->dessinerUn($feuille, $t, $cote);
        }
    }

    /** @param array<string, mixed> $t */
    private function dessinerUn(\GdImage $feuille, array $t, int $cote): void
    {
        $police = self::POLICES[$t['police']] ?? self::POLICES['sans'];
        $fichier = $this->projectDir.'/assets/polices/'.$police['fichier'].'-'.(!empty($t['gras']) ? 'Bold' : 'Regular').'.ttf';
        if (!is_file($fichier) || !function_exists('imagettftext')) {
            return;
        }

        $corps = max(4.0, (float) $t['taille'] / 100 * $cote);       // pixels
        $pt = $corps * 0.75;                                          // GD compte en points à 96 ppp
        $largeur = max(8, (int) round((float) $t['w'] / 100 * $cote));
        $hauteurLigne = self::INTERLIGNE * $corps;

        if (0 !== (int) ($t['courbe'] ?? 0)) {
            $this->dessinerArc($feuille, $t, $cote, $police, $fichier, $corps, $largeur);

            return;
        }

        $lignes = $this->lignes((string) $t['texte'], $fichier, $pt, (float) $largeur);
        if ([] === $lignes) {
            return;
        }
        $hauteur = max((int) round((float) $t['h'] / 100 * $cote), (int) ceil(count($lignes) * $hauteurLigne));

        // Marge de chaque côté pour l'inclinaison de l'italique.
        $italique = !empty($t['italique']);
        $marge = $italique ? (int) ceil(self::PENTE_ITALIQUE * $hauteurLigne * 1.3) : 0;
        $couche = $this->calque($largeur + 2 * $marge, $hauteur);

        [$r, $g, $b] = $this->rvb((string) $t['couleur']);
        $decalage = (int) max(1, round(0.06 * $corps));

        // Ligne de base : demi-interligne + hauteur de la police au-dessus de la base.
        $base = ($hauteurLigne - ($police['asc'] + $police['desc']) * $corps) / 2 + $police['asc'] * $corps;

        foreach ($lignes as $i => $ligne) {
            if ('' === $ligne) {
                continue;
            }
            $boite = imagettfbbox($pt, 0, $fichier, $ligne);
            $l = $boite[2] - $boite[0];
            $x = match ($t['align']) {
                'center' => ($largeur - $l) / 2,
                'right' => $largeur - $l,
                default => 0,
            } - $boite[0];
            $y = $i * $hauteurLigne + $base;

            // Chaque ligne est dessinée sur son propre calque, incliné autour de sa ligne de base si besoin.
            $hauteurCalque = (int) ceil($hauteurLigne * 2);
            $decalageBase = (int) round($hauteurLigne * 0.5);
            $calque = $this->calque($largeur + 2 * $marge, $hauteurCalque);
            $couleur = imagecolorallocate($calque, $r, $g, $b);
            $teinteOmbre = imagecolorallocatealpha($calque, 0, 0, 0, 70);
            $yBase = (int) round($base + $decalageBase);
            if (!empty($t['ombre'])) {
                imagettftext($calque, $pt, 0, (int) round($marge + $x + $decalage), $yBase + $decalage, $teinteOmbre, $fichier, $ligne);
            }
            imagettftext($calque, $pt, 0, (int) round($marge + $x), $yBase, $couleur, $fichier, $ligne);

            if ($italique) {
                $calque = $this->incliner($calque, $yBase);
            }
            imagealphablending($couche, true);
            imagecopy($couche, $calque, 0, (int) round($i * $hauteurLigne - $decalageBase), 0, 0, imagesx($calque), imagesy($calque));
        }

        // Rotation autour du centre de la zone ; le centre de la couche est celui de la zone.
        $rot = (float) ($t['rot'] ?? 0);
        $centreX = (float) $t['x'] / 100 * $cote + $largeur / 2;
        $centreY = (float) $t['y'] / 100 * $cote + (float) $t['h'] / 100 * $cote / 2;
        if (0.0 !== $rot) {
            imagealphablending($couche, false);
            $tournee = imagerotate($couche, -$rot, imagecolorallocatealpha($couche, 0, 0, 0, 127));
            if (false !== $tournee) {
                imagesavealpha($tournee, true);
                $couche = $tournee;
            }
        }
        $centreY = (float) $t['y'] / 100 * $cote + max((float) $t['h'] / 100 * $cote, count($lignes) * $hauteurLigne) / 2;

        imagealphablending($feuille, true);
        imagecopy(
            $feuille,
            $couche,
            (int) round($centreX - imagesx($couche) / 2),
            (int) round($centreY - imagesy($couche) / 2),
            0,
            0,
            imagesx($couche),
            imagesy($couche),
        );
    }

    /**
     * Texte en arc de cercle, lettre par lettre (mêmes calculs que creerArc dans assets/canevas.js).
     * courbe > 0 : en cloche (les bords descendent) ; courbe < 0 : en creux (les bords montent).
     *
     * @param array<string, mixed> $t
     * @param array<string, mixed> $police
     */
    private function dessinerArc(\GdImage $feuille, array $t, int $cote, array $police, string $fichier, float $corps, int $largeur): void
    {
        $texte = mb_substr((string) preg_replace('/\s+/u', ' ', (string) $t['texte']), 0, 300);
        $caracteres = mb_str_split($texte);
        if ([] === $caracteres) {
            return;
        }
        $hauteurLigne = self::INTERLIGNE * $corps;
        $base = ($hauteurLigne - ($police['asc'] + $police['desc']) * $corps) / 2 + $police['asc'] * $corps;

        // Largeurs cumulées mesurées en grand (×8) pour garder la précision malgré les entiers de GD.
        $ptGrand = $corps * 0.75 * 8;
        $prefixes = [0.0];
        $cumul = '';
        foreach ($caracteres as $c) {
            $cumul .= $c;
            $boite = imagettfbbox($ptGrand, 0, $fichier, $cumul);
            $prefixes[] = $boite[2] / 8;
        }
        $longueur = end($prefixes);

        $courbe = (int) $t['courbe'];
        $phi = abs($courbe) / 100 * M_PI;
        $rayon = $largeur / $phi;
        $debut = match ($t['align']) {
            'center' => -$longueur / 2,
            'right' => $largeur / 2 - $longueur,
            default => -$largeur / 2,
        };

        // Zone : centre de la rotation (même hauteur que sur l'écran).
        $hauteurZone = max((float) $t['h'] / 100 * $cote, $hauteurLigne);
        $centreX = (float) $t['x'] / 100 * $cote + $largeur / 2;
        $centreY = (float) $t['y'] / 100 * $cote + $hauteurZone / 2;
        $rot = (float) ($t['rot'] ?? 0);
        $cosR = cos(deg2rad($rot));
        $sinR = sin(deg2rad($rot));
        $versPage = static fn (float $u, float $v): array => [
            $centreX + ($u - $largeur / 2) * $cosR - ($v - $hauteurZone / 2) * $sinR,
            $centreY + ($u - $largeur / 2) * $sinR + ($v - $hauteurZone / 2) * $cosR,
        ];

        $glyphes = [];
        foreach ($caracteres as $i => $c) {
            if (' ' === $c) {
                continue;
            }
            $s = $debut + ($prefixes[$i] + $prefixes[$i + 1]) / 2;
            $alpha = $s / $rayon;
            $u = $largeur / 2 + $rayon * sin($alpha);
            $v = $courbe > 0 ? $base + $rayon - $rayon * cos($alpha) : $base - $rayon + $rayon * cos($alpha);
            [$px, $py] = $versPage($u, $v);
            $glyphes[] = [
                'c' => $c,
                'adv' => $prefixes[$i + 1] - $prefixes[$i],
                'x' => $px,
                'y' => $py,
                'theta' => rad2deg($courbe > 0 ? $alpha : -$alpha) + $rot, // degrés, sens des aiguilles d'une montre
            ];
        }

        [$r, $g, $b] = $this->rvb((string) $t['couleur']);
        $pt = $corps * 0.75;
        $italique = !empty($t['italique']);
        imagealphablending($feuille, true);
        $teinteOmbre = imagecolorallocatealpha($feuille, 0, 0, 0, 70);
        $couleur = imagecolorallocate($feuille, $r, $g, $b);

        if (!empty($t['ombre'])) {
            $d = max(1, round(0.06 * $corps));
            $dx = $d * $cosR - $d * $sinR;
            $dy = $d * $sinR + $d * $cosR;
            foreach ($glyphes as $gl) {
                $this->glyphe($feuille, $gl, $dx, $dy, $pt, $fichier, $teinteOmbre, $italique, $hauteurLigne, $corps, $base);
            }
        }
        foreach ($glyphes as $gl) {
            $this->glyphe($feuille, $gl, 0.0, 0.0, $pt, $fichier, $couleur, $italique, $hauteurLigne, $corps, $base);
        }
    }

    /** @param array{c: string, adv: float, x: float, y: float, theta: float} $gl */
    private function glyphe(\GdImage $feuille, array $gl, float $dx, float $dy, float $pt, string $fichier, int $couleur, bool $italique, float $hauteurLigne, float $corps, float $base): void
    {
        $theta = deg2rad($gl['theta']);
        $cx = $gl['x'] + $dx;
        $cy = $gl['y'] + $dy;

        if (!$italique) {
            // Origine de la lettre : milieu de sa ligne de base reculé d'une demi-largeur le long de la tangente.
            $ox = $cx - $gl['adv'] / 2 * cos($theta);
            $oy = $cy - $gl['adv'] / 2 * sin($theta);
            imagettftext($feuille, $pt, -$gl['theta'], (int) round($ox), (int) round($oy), $couleur, $fichier, $gl['c']);

            return;
        }

        // Italique : la lettre est dessinée sur un petit calque, inclinée, puis tournée autour de sa ligne de base.
        $marge = (int) ceil($corps * 0.6);
        $lc = (int) ceil($gl['adv'] + 2 * $marge);
        $hc = (int) ceil($hauteurLigne * 2);
        $calque = $this->calque($lc, $hc);
        $rvb = imagecolorsforindex($feuille, $couleur);
        $teinte = imagecolorallocatealpha($calque, $rvb['red'], $rvb['green'], $rvb['blue'], $rvb['alpha']);
        $yBase = (int) round($hc / 2);
        imagettftext($calque, $pt, 0, (int) round($marge), $yBase, $teinte, $fichier, $gl['c']);
        $calque = $this->incliner($calque, $yBase);
        imagealphablending($calque, false);
        $tourne = imagerotate($calque, -$gl['theta'], imagecolorallocatealpha($calque, 0, 0, 0, 127));
        if (false === $tourne) {
            return;
        }
        imagesavealpha($tourne, true);
        imagealphablending($feuille, true);
        imagecopy($feuille, $tourne, (int) round($cx - imagesx($tourne) / 2), (int) round($cy - imagesy($tourne) / 2), 0, 0, imagesx($tourne), imagesy($tourne));
    }

    /** Incline le calque autour de la ligne de base $yBase en décalant chaque rangée de pixels. */
    private function incliner(\GdImage $calque, int $yBase): \GdImage
    {
        $l = imagesx($calque);
        $h = imagesy($calque);
        $sortie = imagecreatetruecolor($l, $h);
        imagealphablending($sortie, false);
        imagesavealpha($sortie, true);
        imagefill($sortie, 0, 0, imagecolorallocatealpha($sortie, 0, 0, 0, 127));
        for ($y = 0; $y < $h; ++$y) {
            $decalage = (int) round(self::PENTE_ITALIQUE * ($yBase - $y));
            imagecopy($sortie, $calque, $decalage, $y, 0, $y, $l, 1);
        }
        imagealphablending($sortie, true);

        return $sortie;
    }

    private function calque(int $largeur, int $hauteur): \GdImage
    {
        $calque = imagecreatetruecolor($largeur, $hauteur);
        imagealphablending($calque, false);
        imagesavealpha($calque, true);
        imagefill($calque, 0, 0, imagecolorallocatealpha($calque, 0, 0, 0, 127));
        imagealphablending($calque, true);

        return $calque;
    }

    /**
     * Découpe le texte en lignes qui tiennent dans $largeur, comme le fait le navigateur (retours à la ligne manuels
     * conservés, coupure aux espaces, mot trop long coupé au caractère).
     *
     * @return list<string>
     */
    private function lignes(string $texte, string $fichier, float $pt, float $largeur): array
    {
        $resultat = [];
        foreach (explode("\n", $texte) as $paragraphe) {
            if ('' === trim($paragraphe)) {
                $resultat[] = '';
                continue;
            }
            $courante = '';
            foreach (preg_split('/( )/u', $paragraphe, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $mot) {
                $essai = $courante.$mot;
                if ('' === $courante || $this->largeurTexte(rtrim($essai), $fichier, $pt) <= $largeur) {
                    $courante = $essai;
                    // Un mot seul plus large que la zone : coupé au caractère.
                    while ($this->largeurTexte(rtrim($courante), $fichier, $pt) > $largeur && mb_strlen($courante) > 1) {
                        $coupe = $courante;
                        while (mb_strlen($coupe) > 1 && $this->largeurTexte($coupe, $fichier, $pt) > $largeur) {
                            $coupe = mb_substr($coupe, 0, -1);
                        }
                        $resultat[] = $coupe;
                        $courante = mb_substr($courante, mb_strlen($coupe));
                    }
                    continue;
                }
                $resultat[] = rtrim($courante);
                $courante = ltrim($mot);
            }
            $resultat[] = rtrim($courante);
        }

        return $resultat;
    }

    private function largeurTexte(string $texte, string $fichier, float $pt): float
    {
        if ('' === $texte) {
            return 0.0;
        }
        $boite = imagettfbbox($pt, 0, $fichier, $texte);

        return (float) ($boite[2] - $boite[0]);
    }

    private function nombre(mixed $valeur, float $min, float $max): ?float
    {
        if (!is_numeric($valeur)) {
            return null;
        }

        return min(max((float) $valeur, $min), $max);
    }

    /** @return array{int, int, int} */
    private function rvb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }
}
