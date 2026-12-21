<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Service;

use App\Entity\Album;
use App\Entity\Voyage;
use App\Repository\PageCanevasRepository;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Environment;

/**
 * Fabrique le PDF du livre (format carré 21 x 21 cm) : une photo par page, entière, sans recadrage.
 * Les images sont réduites à 2000 px (environ 270 dpi sur la page) et intégrées au document.
 */
final class LivrePdf
{
    private const LARGEUR = 186.0;     // zone utile en mm (21 cm moins 2 marges de 12 mm)
    private const HAUTEUR = 186.0;
    private const ENTETE = 12.0;       // titre de la journée
    private const ECART = 3.0;
    private const SECURITE = 8.0;      // marge pour ne jamais déborder sur une page de plus
    private const COTE_MAX = 2000;     // pixels

    public function __construct(
        private readonly PhotoStockage $stockage,
        private readonly CarteStatique $cartes,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        private readonly JoursVoyage $jours,
        private readonly Albums $albums,
        private readonly PageCanevasRepository $pagesCanevas,
        private readonly Environment $twig,
        private readonly Fonds $fonds,
        private readonly TextesCanevas $textes,
    ) {
    }

    /**
     * Le PDF complet d'un album du voyage (l'album en cours si aucun nom n'est donné), selon sa mise en page.
     */
    public function livre(Voyage $voyage, ?string $nomAlbum = null): string
    {
        // Si la carte de la destination n'a pas pu être téléchargée à la création, on réessaie ici.
        if (null !== $voyage->getLieuLat() && !$this->cartes->existe($voyage)) {
            try {
                $this->cartes->generer($voyage);
            } catch (\Throwable) {
            }
        }

        $album = $this->albums->courant($voyage, $nomAlbum);
        if ('canevas' === $album->getMode()) {
            $donnees = $this->donneesCanevas($voyage, $this->pagesCanevas->duVoyage($voyage, $album->getNom()), $album);
            $html = $this->twig->render('livre/pdf-canevas.html.twig', $donnees);
        } else {
            $donnees = $this->donnees($voyage, $this->jours->construire($voyage), $album->getTextes(), $album);
            $html = $this->twig->render('livre/pdf.html.twig', $donnees);
        }

        return $this->produire($html);
    }

    /**
     * @param list<array{date: \DateTimeImmutable, libelle: string, numero: ?int, photos: list<\App\Entity\Photo>}> $jours
     * @param array<string, string>                                                                                $textes Y-m-d => texte du jour
     *
     * @return array<string, mixed> données pour le gabarit livre/pdf.html.twig
     */
    public function donnees(Voyage $voyage, array $jours, array $textes, ?Album $album = null): array
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);

        // Couverture : la carte de la destination, sinon la première photo.
        $source = null;
        if ($this->cartes->existe($voyage)) {
            $source = $this->cartes->chemin($voyage);
        } else {
            foreach ($voyage->getPhotos() as $photo) {
                $source = $this->stockage->chemin($photo, 'o');
                break;
            }
        }
        $couverture = null !== $source ? $this->recadrer($source, self::LARGEUR, 118.0) : null;

        $pages = [];
        foreach ($jours as $jour) {
            $texte = trim($textes[$jour['date']->format('Y-m-d')] ?? '');
            $premiere = true;

            // Un texte très long a sa propre page, avant les photos du jour.
            if ('' !== $texte && $this->hauteurTexte($texte) > 100.0) {
                $pages[] = [
                    'titre' => $this->titreJour($jour, false),
                    'texte' => $texte,
                    'hauteurTexte' => 0.0,
                    'photo' => null,
                    'zonePhoto' => 0.0,
                ];
                $texte = '';
                $premiere = false;
            }

            foreach ($jour['photos'] as $photo) {
                $hTexte = '' !== $texte ? $this->hauteurTexte($texte) : 0.0;
                $dispo = self::HAUTEUR - self::ENTETE - self::ECART - self::SECURITE
                    - ($hTexte > 0 ? $hTexte + self::ECART : 0.0);

                $image = $this->reduire($this->stockage->chemin($photo, 'o'));
                $pages[] = [
                    'titre' => $this->titreJour($jour, !$premiere),
                    'texte' => $premiere && '' !== $texte ? $texte : '',
                    'hauteurTexte' => $premiere ? $hTexte : 0.0,
                    'photo' => null === $image ? null : $this->ajuster($image, self::LARGEUR, max($dispo, 30.0)),
                    'zonePhoto' => max($dispo, 30.0),
                ];
                $premiere = false;
                $texte = '';
            }
        }

        return [
            'titre' => $album?->getTitre() ?: $voyage->getNom(),
            'sousTitre' => $album?->getSousTitre() ?: $voyage->getLieuNom(),
            'dates' => 'Du '.$voyage->getDateDebut()->format('d/m/Y').' au '.$voyage->getDateFin()->format('d/m/Y'),
            'couverture' => $couverture,
            'pages' => $pages,
            'fond' => $this->fonds->imageDonnees($album?->getFond(), $this->photosDuVoyage($voyage), $this->ouvreur()),
            'css' => (string) file_get_contents($this->projectDir.'/assets/styles/livre-pdf.css'),
        ];
    }

    /**
     * Livre composé sur le canevas : la couverture, puis chaque page du canevas dessinée en une image carrée
     * (chaque photo entière dans son rectangle).
     *
     * @param list<\App\Entity\PageCanevas> $pagesCanevas
     *
     * @return array<string, mixed> données pour le gabarit livre/pdf-canevas.html.twig
     */
    public function donneesCanevas(Voyage $voyage, array $pagesCanevas, ?Album $album = null): array
    {
        $donnees = $this->donnees($voyage, [], [], $album);

        $photos = $this->photosDuVoyage($voyage);

        $feuilles = [];
        foreach ($pagesCanevas as $page) {
            $feuille = $this->composerFeuille($page->getBlocs(), $photos, $page->getFond() ?? $album?->getFond(), $page->getTextes());
            if (null !== $feuille) {
                $feuilles[] = $feuille;
            }
        }

        $donnees['feuilles'] = $feuilles;
        $donnees['css'] = (string) file_get_contents($this->projectDir.'/assets/styles/livre-pdf-canevas.css');

        return $donnees;
    }

    public function produire(string $html): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Serif');
        $options->set('chroot', $this->projectDir);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper([0, 0, 595.2756, 595.2756]); // 210 x 210 mm en points
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /**
     * Dessine une page du canevas en 2480 px de côté (300 dpi sur 21 cm).
     *
     * @param list<array{x: float, y: float, w: float, h: float, photo: ?int}> $blocs
     * @param array<int, \App\Entity\Photo>                                  $photos
     * @param array<string, mixed>|null                                        $fond
     * @param list<array<string, mixed>>                                       $textes
     *
     * @return array{src: string, largeur: int, hauteur: int}|null
     */
    private function composerFeuille(array $blocs, array $photos, ?array $fond = null, array $textes = []): ?array
    {
        $cote = 2480;
        $feuille = imagecreatetruecolor($cote, $cote);
        $this->fonds->dessiner($feuille, $fond, $cote, $photos, $this->ouvreur());

        foreach ($blocs as $bloc) {
            $photo = $photos[$bloc['photo'] ?? 0] ?? null;
            if (null === $photo) {
                continue;
            }
            $source = $this->ouvrir($this->stockage->chemin($photo, 'o'));
            if (null === $source) {
                continue;
            }

            $zoneX = $bloc['x'] / 100 * $cote;
            $zoneY = $bloc['y'] / 100 * $cote;
            $zoneL = $bloc['w'] / 100 * $cote;
            $zoneH = $bloc['h'] / 100 * $cote;
            $l = imagesx($source);
            $h = imagesy($source);
            $echelle = min($zoneL / $l, $zoneH / $h);
            $largeur = max(1, (int) round($l * $echelle));
            $hauteur = max(1, (int) round($h * $echelle));

            imagecopyresampled(
                $feuille,
                $source,
                (int) round($zoneX + ($zoneL - $largeur) / 2),
                (int) round($zoneY + ($zoneH - $hauteur) / 2),
                0,
                0,
                $largeur,
                $hauteur,
                $l,
                $h,
            );
            unset($source);
        }

        $this->textes->dessiner($feuille, $textes, $cote);

        $image = $this->encoder($feuille);
        if (null === $image) {
            return null;
        }

        // 793 px CSS = 209,8 mm : la page reste entière sans déborder sur une page de plus.
        return ['src' => $image['src'], 'largeur' => 793, 'hauteur' => 793];
    }

    /** @return array<int, \App\Entity\Photo> */
    private function photosDuVoyage(Voyage $voyage): array
    {
        $photos = [];
        foreach ($voyage->getPhotos() as $photo) {
            $photos[$photo->getId()] = $photo;
        }

        return $photos;
    }

    /** @return callable(\App\Entity\Photo): ?\GdImage */
    private function ouvreur(): callable
    {
        return fn (\App\Entity\Photo $photo): ?\GdImage => $this->ouvrir($this->stockage->chemin($photo, 'o'));
    }

    private function titreJour(array $jour, bool $suite): string
    {
        return ($jour['numero'] ? 'Jour '.$jour['numero'].' · ' : '').$jour['libelle'].($suite ? ' (suite)' : '');
    }

    /** Hauteur estimée (mm) d'un texte en corps 10 pt sur toute la largeur utile. */
    private function hauteurTexte(string $texte): float
    {
        $lignes = 0;
        foreach (preg_split('/\R/u', $texte) ?: [] as $ligne) {
            $lignes += max(1, (int) ceil(mb_strlen($ligne) / 78));
        }

        return $lignes * 5.4 + 2.0;
    }

    /**
     * Réduit l'image à 2000 px au plus sur son grand côté, redresse selon l'EXIF et l'enregistre en JPEG.
     *
     * @return array{src: string, l: int, h: int}|null
     */
    private function reduire(string $chemin): ?array
    {
        $image = $this->ouvrir($chemin);
        if (null === $image) {
            return null;
        }
        $l = imagesx($image);
        $h = imagesy($image);
        $echelle = min(1.0, self::COTE_MAX / max($l, $h));
        if ($echelle < 1.0) {
            $image = $this->redimensionner($image, (int) round($l * $echelle), (int) round($h * $echelle));
        }

        return $this->encoder($image);
    }

    /** Recadre l'image au centre au format $largeur x $hauteur (mm) pour la couverture. */
    private function recadrer(string $chemin, float $largeur, float $hauteur): ?array
    {
        $image = $this->ouvrir($chemin);
        if (null === $image) {
            return null;
        }
        $l = imagesx($image);
        $h = imagesy($image);
        $ratio = $largeur / $hauteur;

        if ($l / $h > $ratio) {
            $nl = (int) round($h * $ratio);
            $x = (int) round(($l - $nl) / 2);
            $zone = imagecrop($image, ['x' => $x, 'y' => 0, 'width' => $nl, 'height' => $h]);
        } else {
            $nh = (int) round($l / $ratio);
            $y = (int) round(($h - $nh) / 2);
            $zone = imagecrop($image, ['x' => 0, 'y' => $y, 'width' => $l, 'height' => $nh]);
        }
        if (false === $zone) {
            return null;
        }
        $encodee = $this->encoder($zone);
        if (null === $encodee) {
            return null;
        }

        return $this->ajuster($encodee, $largeur, $hauteur);
    }

    /**
     * Dimensions en pixels CSS (96 par pouce) d'une image contenue dans $largeur x $hauteur (mm), centrée.
     *
     * @param array{src: string, l: int, h: int} $image
     *
     * @return array{src: string, largeur: int, hauteur: int}
     */
    private function ajuster(array $image, float $largeur, float $hauteur): array
    {
        $ratio = $image['l'] / $image['h'];
        $w = min($largeur, $hauteur * $ratio);
        $h = $w / $ratio;

        return [
            'src' => $image['src'],
            'largeur' => (int) floor($w * 96 / 25.4),
            'hauteur' => (int) floor($h * 96 / 25.4),
        ];
    }

    private function ouvrir(string $chemin): ?\GdImage
    {
        if (!is_file($chemin) || !function_exists('imagecreatefromstring')) {
            return null;
        }
        $donnees = @file_get_contents($chemin);
        $image = false === $donnees ? false : @imagecreatefromstring($donnees);
        if (false === $image) {
            return null;
        }

        // Redresse selon l'orientation EXIF (les JPEG de téléphone sont souvent « couchés » dans le fichier).
        if (function_exists('exif_read_data') && str_starts_with((string) $donnees, "\xFF\xD8")) {
            $exif = @exif_read_data($chemin);
            $orientation = (int) ($exif['Orientation'] ?? 1);
            $angle = match ($orientation) {
                3 => 180,
                6 => -90,
                8 => 90,
                default => 0,
            };
            if (0 !== $angle) {
                $tournee = imagerotate($image, $angle, 0);
                if (false !== $tournee) {
                    $image = $tournee;
                }
            }
        }

        return $image;
    }

    private function redimensionner(\GdImage $image, int $largeur, int $hauteur): \GdImage
    {
        $nouvelle = imagecreatetruecolor($largeur, $hauteur);
        imagefill($nouvelle, 0, 0, imagecolorallocate($nouvelle, 255, 255, 255));
        imagecopyresampled($nouvelle, $image, 0, 0, 0, 0, $largeur, $hauteur, imagesx($image), imagesy($image));

        return $nouvelle;
    }

    /** @return array{src: string, l: int, h: int}|null */
    private function encoder(\GdImage $image): ?array
    {
        $l = imagesx($image);
        $h = imagesy($image);

        // Fond blanc pour les images à transparence (PNG, WebP).
        $fond = imagecreatetruecolor($l, $h);
        imagefill($fond, 0, 0, imagecolorallocate($fond, 255, 255, 255));
        imagecopy($fond, $image, 0, 0, 0, 0, $l, $h);

        ob_start();
        imagejpeg($fond, null, 85);
        $jpeg = (string) ob_get_clean();
        if ('' === $jpeg) {
            return null;
        }

        return ['src' => 'data:image/jpeg;base64,'.base64_encode($jpeg), 'l' => $l, 'h' => $h];
    }
}
