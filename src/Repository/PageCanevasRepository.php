<?php
/**
 * Copyright (c) Pace Gregory. Tous droits réservés.
 */

namespace App\Repository;

use App\Entity\PageCanevas;
use App\Entity\Voyage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PageCanevas>
 */
class PageCanevasRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PageCanevas::class);
    }

    public const DEFAUT = 'Mise en page 1';

    /** @return list<PageCanevas> les pages d'une mise en page, dans l'ordre */
    public function duVoyage(Voyage $voyage, string $maquette = self::DEFAUT): array
    {
        return $this->findBy(['voyage' => $voyage, 'maquette' => $maquette], ['position' => 'ASC', 'id' => 'ASC']);
    }

    /** @return list<string> les noms des mises en page du voyage, dans l'ordre de création */
    public function maquettes(Voyage $voyage): array
    {
        $lignes = $this->createQueryBuilder('p')
            ->select('p.maquette AS nom', 'MIN(p.id) AS premiere')
            ->where('p.voyage = :voyage')
            ->setParameter('voyage', $voyage)
            ->groupBy('p.maquette')
            ->orderBy('premiere', 'ASC')
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $ligne): string => (string) $ligne['nom'], $lignes);
    }
}
