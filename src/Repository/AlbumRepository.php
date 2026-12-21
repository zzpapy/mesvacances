<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Repository;

use App\Entity\Album;
use App\Entity\Voyage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Album>
 */
class AlbumRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Album::class);
    }

    /** @return list<Album> les albums d'un voyage, du plus ancien au plus récent */
    public function duVoyage(Voyage $voyage): array
    {
        return $this->findBy(['voyage' => $voyage], ['id' => 'ASC']);
    }
}
