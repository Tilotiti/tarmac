<?php

namespace App\Service\Membership;

use App\Entity\Membership;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Les écritures d'une adhésion.
 */
class MembershipManager
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * Note la visite du membre dans son club, une fois par jour au plus. La date déjà chargée suffit à décider :
     * une page de plus le même jour ne coûte aucune requête. L'écriture passe par un UPDATE ciblé, pour ne pas
     * enregistrer au passage une autre entité modifiée pendant la requête.
     *
     * @return bool vrai quand la date a changé
     */
    public function markVisit(Membership $membership, ?\DateTimeImmutable $now = null): bool
    {
        $now ??= new \DateTimeImmutable();
        $lastVisitAt = $membership->getLastVisitAt();
        if (null !== $lastVisitAt && $lastVisitAt->setTimezone($now->getTimezone())->format('Y-m-d') === $now->format('Y-m-d')) {
            return false;
        }

        $this->entityManager->createQueryBuilder()
            ->update(Membership::class, 'membership')
            ->set('membership.lastVisitAt', ':now')
            ->where('membership.id = :id')
            ->setParameter('now', $now, 'datetimetz_immutable')
            ->setParameter('id', $membership->getId())
            ->getQuery()
            ->execute();
        $membership->setLastVisitAt($now);

        return true;
    }
}
