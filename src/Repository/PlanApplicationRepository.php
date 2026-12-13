<?php

namespace App\Repository;

use App\Entity\Club;
use App\Entity\Equipment;
use App\Entity\Enum\EquipmentType;
use App\Entity\Plan;
use App\Entity\PlanApplication;
use App\Service\ClubResolver;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<PlanApplication>
 */
class PlanApplicationRepository extends ServiceEntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly ClubResolver $clubResolver
    ) {
        parent::__construct($registry, PlanApplication::class);
    }

    /**
     * Base query with club context automatically applied via ClubResolver
     */
    public function queryAll(): QueryBuilder
    {
        $club = $this->clubResolver->getClub();
        
        if (!$club) {
            throw new \RuntimeException('Club context is required for queryAll()');
        }

        return $this->createQueryBuilder('planApplication')
            ->join('planApplication.plan', 'plan')
            ->where('plan.club = :club')
            ->setParameter('club', $club);
    }

    /**
     * Le plan en cours d'un équipement : non annulé, avec au moins une tâche à finir,
     * à l'échéance la plus proche (les plans sans échéance passent après).
     */
    public function findCurrent(Equipment $equipment): ?PlanApplication
    {
        return $this->createQueryBuilder('planApplication')
            ->addSelect('CASE WHEN planApplication.dueAt IS NULL THEN 1 ELSE 0 END AS HIDDEN noDueDate')
            ->where('planApplication.equipment = :equipment')
            ->andWhere('planApplication.cancelledBy IS NULL')
            ->andWhere('EXISTS (SELECT task.id FROM App\Entity\Task task WHERE task.planApplication = planApplication AND task.status IN (:unfinished))')
            ->setParameter('equipment', $equipment)
            ->setParameter('unfinished', ['open', 'done'])
            ->orderBy('noDueDate', 'ASC')
            ->addOrderBy('planApplication.dueAt', 'ASC')
            ->addOrderBy('planApplication.id', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function filterByPlan(QueryBuilder $qb, Plan $plan): QueryBuilder
    {
        return $qb
            ->andWhere('planApplication.plan = :plan')
            ->setParameter('plan', $plan);
    }

    public function filterByEquipment(QueryBuilder $qb, Equipment $equipment): QueryBuilder
    {
        return $qb
            ->andWhere('planApplication.equipment = :equipment')
            ->setParameter('equipment', $equipment);
    }

    public function filterByEquipmentType(QueryBuilder $qb, EquipmentType $type): QueryBuilder
    {
        return $qb
            ->join('planApplication.equipment', 'equipment')
            ->andWhere('equipment.type = :equipmentType')
            ->setParameter('equipmentType', $type);
    }

    public function filterByCancelled(QueryBuilder $qb, bool $cancelled): QueryBuilder
    {
        if ($cancelled) {
            return $qb->andWhere('planApplication.cancelledBy IS NOT NULL');
        }
        
        return $qb->andWhere('planApplication.cancelledBy IS NULL');
    }

    public function filterByDueDate(QueryBuilder $qb, string $filter): QueryBuilder
    {
        $now = new \DateTimeImmutable();
        
        if ($filter === 'end_of_week') {
            $endOfWeek = $now->modify('Sunday this week')->setTime(23, 59, 59);
            return $qb
                ->andWhere('planApplication.dueAt <= :endOfWeek')
                ->setParameter('endOfWeek', $endOfWeek);
        }
        
        if ($filter === 'end_of_month') {
            $endOfMonth = $now->modify('last day of this month')->setTime(23, 59, 59);
            return $qb
                ->andWhere('planApplication.dueAt <= :endOfMonth')
                ->setParameter('endOfMonth', $endOfMonth);
        }
        
        // 'all' - no filter
        return $qb;
    }

    public function orderByDueDate(QueryBuilder $qb, string $direction = 'ASC'): QueryBuilder
    {
        return $qb
            ->addOrderBy('planApplication.dueAt', $direction)
            ->addOrderBy('planApplication.appliedAt', 'DESC');
    }

    public function countActiveByClub(Club $club): int
    {
        $queryBuilder = $this->createQueryBuilder('planApplication')
            ->select('COUNT(planApplication.id)')
            ->join('planApplication.equipment', 'equipment')
            ->andWhere('equipment.club = :club')
            ->setParameter('club', $club);
        $this->filterByCancelled($queryBuilder, false);

        return (int) $queryBuilder->getQuery()->getSingleScalarResult();
    }
}

