<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Service;

use App\Entity\Photo;
use App\Entity\Voyage;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Range les photos envoyées dans var/photos/<id du voyage>/ (hors du dossier public),
 * lit la date et la position dans la photo quand elles y sont, et fabrique une miniature.
 */
final class PhotoStockage
{
    private const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /**
     * @throws \InvalidArgumentException si le fichier n'est pas une photo acceptée
     */
    public function enregistrer(
        Voyage $voyage,
        UploadedFile $fichier,
        ?string $auteur,
        ?string $dateLocale,
        ?float $latitude,
        ?float $longitude,
    ): Photo {
        $mime = $fichier->getMimeType();
        if (null === $mime || !isset(self::TYPES[$mime])) {
            throw new \InvalidArgumentException('Format non pris en charge : utilise une photo JPEG, PNG ou WebP.');
        }

        $nomOriginal = mb_substr($fichier->getClientOriginalName(), 0, 255);
        $dossier = $this->dossier($voyage);
        if (!is_dir($dossier) && !mkdir($dossier, 0775, true) && !is_dir($dossier)) {
            throw new \RuntimeException('Impossible de créer le dossier des photos.');
        }

        $nom = bin2hex(random_bytes(12)).'.'.self::TYPES[$mime];
        $fichier->move($dossier, $nom);
        $chemin = $dossier.'/'.$nom;

        $exif = $this->lireExif($chemin, $mime);

        // Date : celle de la prise de vue (métadonnées de la photo), sinon celle du fichier, sinon celle d'aujourd'hui.
        $dateFichier = $this->lireDateLocale($dateLocale);
        if (null !== $exif['date']) {
            $prisLe = $exif['date'];
            $source = 'exif';
        } elseif (null !== $dateFichier) {
            $prisLe = $dateFichier;
            $source = 'fichier';
        } else {
            $prisLe = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris'));
            $source = 'envoi';
        }

        $this->creerMiniature($chemin, $exif['orientation']);

        return (new Photo())
            ->setVoyage($voyage)
            ->setFichier($nom)
            ->setNomOriginal($nomOriginal)
            ->setAuteur($auteur)
            ->setPrisLe($prisLe)
            ->setDateSource($source)
            ->setJour($prisLe->setTime(0, 0))
            ->setLatitude($exif['lat'] ?? $latitude)
            ->setLongitude($exif['lng'] ?? $longitude);
    }

    /**
     * Chemin du fichier à servir : 'm' = miniature (si elle existe), 'o' = original.
     */
    public function chemin(Photo $photo, string $taille): string
    {
        $original = $this->dossier($photo->getVoyage()).'/'.$photo->getFichier();
        if ('m' === $taille) {
            $mini = $this->cheminMiniature($original);
            if (is_file($mini)) {
                return $mini;
            }
        }

        return $original;
    }

    public function supprimerFichiers(Photo $photo): void
    {
        $original = $this->dossier($photo->getVoyage()).'/'.$photo->getFichier();
        foreach ([$original, $this->cheminMiniature($original)] as $chemin) {
            if (is_file($chemin)) {
                @unlink($chemin);
            }
        }
    }

    private function dossier(Voyage $voyage): string
    {
        return $this->projectDir.'/var/photos/'.$voyage->getId();
    }

    private function cheminMiniature(string $original): string
    {
        return preg_replace('/\.[a-z0-9]+$/i', '', $original).'_m.jpg';
    }

    private function lireDateLocale(?string $texte): ?\DateTimeImmutable
    {
        if (null === $texte || '' === $texte) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s', $texte);
        if (false === $date || (int) $date->format('Y') < 1990) {
            return null;
        }

        return $date;
    }

    /**
     * @return array{date: ?\DateTimeImmutable, lat: ?float, lng: ?float, orientation: int}
     */
    private function lireExif(string $chemin, string $mime): array
    {
        $vide = ['date' => null, 'lat' => null, 'lng' => null, 'orientation' => 1];
        if ('image/jpeg' !== $mime || !function_exists('exif_read_data')) {
            return $vide;
        }

        $exif = @exif_read_data($chemin, 'ANY_TAG', false);
        if (!is_array($exif)) {
            return $vide;
        }

        $resultat = $vide;

        foreach (['DateTimeOriginal', 'DateTimeDigitized', 'DateTime'] as $cle) {
            if (!empty($exif[$cle]) && is_string($exif[$cle])) {
                $date = \DateTimeImmutable::createFromFormat('Y:m:d H:i:s', $exif[$cle]);
                if (false !== $date && (int) $date->format('Y') >= 1990) {
                    $resultat['date'] = $date;
                    break;
                }
            }
        }

        if (isset($exif['GPSLatitude'], $exif['GPSLatitudeRef'], $exif['GPSLongitude'], $exif['GPSLongitudeRef'])
            && is_array($exif['GPSLatitude']) && is_array($exif['GPSLongitude'])) {
            $lat = $this->gpsEnDecimal($exif['GPSLatitude'], (string) $exif['GPSLatitudeRef']);
            $lng = $this->gpsEnDecimal($exif['GPSLongitude'], (string) $exif['GPSLongitudeRef']);
            if (null !== $lat && null !== $lng && !(0.0 === $lat && 0.0 === $lng)) {
                $resultat['lat'] = $lat;
                $resultat['lng'] = $lng;
            }
        }

        if (isset($exif['Orientation'])) {
            $resultat['orientation'] = (int) $exif['Orientation'];
        }

        return $resultat;
    }

    /**
     * @param array<int, string> $coordonnee degrés, minutes, secondes sous forme « num/den »
     */
    private function gpsEnDecimal(array $coordonnee, string $reference): ?float
    {
        if (count($coordonnee) < 3) {
            return null;
        }
        $valeur = $this->fraction($coordonnee[0]) + $this->fraction($coordonnee[1]) / 60 + $this->fraction($coordonnee[2]) / 3600;

        return in_array(strtoupper($reference), ['S', 'W'], true) ? -$valeur : $valeur;
    }

    private function fraction(string $texte): float
    {
        $morceaux = explode('/', $texte);
        if (2 === count($morceaux) && (float) $morceaux[1] > 0) {
            return (float) $morceaux[0] / (float) $morceaux[1];
        }

        return (float) $texte;
    }

    private function creerMiniature(string $chemin, int $orientation): void
    {
        if (!function_exists('imagecreatefromstring')) {
            return;
        }

        try {
            @ini_set('memory_limit', '512M');
            $donnees = file_get_contents($chemin);
            if (false === $donnees) {
                return;
            }
            $source = @imagecreatefromstring($donnees);
            unset($donnees);
            if (false === $source) {
                return;
            }

            $angles = [3 => 180, 6 => -90, 8 => 90];
            if (isset($angles[$orientation])) {
                $tournee = imagerotate($source, $angles[$orientation], 0);
                if (false !== $tournee) {
                    $source = $tournee;
                }
            }

            $largeur = imagesx($source);
            $hauteur = imagesy($source);
            $ratio = min(1, 600 / max($largeur, $hauteur));
            $nouvelleLargeur = max(1, (int) round($largeur * $ratio));
            $nouvelleHauteur = max(1, (int) round($hauteur * $ratio));

            $mini = imagecreatetruecolor($nouvelleLargeur, $nouvelleHauteur);
            imagefill($mini, 0, 0, imagecolorallocate($mini, 255, 255, 255));
            imagecopyresampled($mini, $source, 0, 0, 0, 0, $nouvelleLargeur, $nouvelleHauteur, $largeur, $hauteur);
            imagejpeg($mini, $this->cheminMiniature($chemin), 78);
        } catch (\Throwable) {
            // Pas de miniature : l'original sera servi à la place.
        }
    }
}
