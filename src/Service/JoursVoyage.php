<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Service;

use App\Entity\Photo;
use App\Entity\Voyage;

/**
 * Regroupe les photos d'un voyage jour par jour.
 */
final class JoursVoyage
{
    private \IntlDateFormatter $format;

    public function __construct()
    {
        $this->format = new \IntlDateFormatter('fr_FR', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, null, null, 'EEEE d MMMM yyyy');
    }

    /**
     * @return list<array{date: \DateTimeImmutable, libelle: string, numero: ?int, photos: list<Photo>}>
     */
    public function construire(Voyage $voyage): array
    {
        $groupes = [];
        foreach ($voyage->getPhotos() as $photo) {
            $groupes[$photo->getJour()->format('Y-m-d')][] = $photo;
        }
        ksort($groupes);

        $debut = $voyage->getDateDebut()->setTime(0, 0);
        $duree = (int) $debut->diff($voyage->getDateFin()->setTime(0, 0))->days + 1;

        $jours = [];
        foreach ($groupes as $cle => $photos) {
            $date = new \DateTimeImmutable($cle);
            $numero = (int) $debut->diff($date)->format('%r%a') + 1;
            $jours[] = [
                'date' => $date,
                'libelle' => ucfirst((string) $this->format->format($date)),
                'numero' => ($numero >= 1 && $numero <= $duree) ? $numero : null,
                'photos' => $photos,
            ];
        }

        return $jours;
    }

    /**
     * Points du parcours, dans l'ordre des jours : les photos prises au même endroit
     * (à 1 km près) le même jour ne font qu'un point.
     *
     * @param list<array{numero: ?int, libelle: string, photos: list<Photo>}> $jours
     *
     * @return list<array{lat: float, lng: float, nb: int, numero: ?int, libelle: string}>
     */
    public function lieux(array $jours): array
    {
        $lieux = [];
        foreach ($jours as $jour) {
            $index = [];
            foreach ($jour['photos'] as $photo) {
                $lat = $photo->getLatitude();
                $lng = $photo->getLongitude();
                if (null === $lat || null === $lng) {
                    continue;
                }
                $cle = round($lat, 2).','.round($lng, 2);
                if (!isset($index[$cle])) {
                    $index[$cle] = count($lieux);
                    $lieux[] = ['lat' => $lat, 'lng' => $lng, 'nb' => 0, 'numero' => $jour['numero'], 'libelle' => $jour['libelle']];
                }
                ++$lieux[$index[$cle]]['nb'];
            }
        }

        return $lieux;
    }

    /**
     * Nombre de photos sans position, donc absentes de la carte.
     *
     * @param list<array{photos: list<Photo>}> $jours
     */
    public function sansLieu(array $jours): int
    {
        $total = 0;
        foreach ($jours as $jour) {
            foreach ($jour['photos'] as $photo) {
                if (null === $photo->getLatitude() || null === $photo->getLongitude()) {
                    ++$total;
                }
            }
        }

        return $total;
    }
}
