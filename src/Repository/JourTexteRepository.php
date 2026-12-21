<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Repository;

use App\Entity\JourTexte;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<JourTexte>
 */
class JourTexteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, JourTexte::class);
    }
}
