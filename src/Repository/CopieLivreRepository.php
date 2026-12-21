<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Repository;

use App\Entity\CopieLivre;
use App\Entity\Voyage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<CopieLivre>
 */
class CopieLivreRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CopieLivre::class);
    }

    /** @return list<CopieLivre> */
    public function duVoyage(Voyage $voyage): array
    {
        return $this->findBy(['voyage' => $voyage], ['createdAt' => 'DESC', 'id' => 'DESC']);
    }
}
