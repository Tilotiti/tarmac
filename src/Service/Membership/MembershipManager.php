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
     * Note le jour de la visite du membre dans son club, une fois par jour au plus. La date déjà chargée suffit à décider :
     * une page de plus le même jour ne coûte aucune requête. L'écriture passe par un UPDATE ciblé, pour ne pas
     * enregistrer au passage une autre entité modifiée pendant la requête.
     *
     * @return bool vrai quand la date a changé
     */
    public function markVisit(Membership $membership, ?\DateTimeImmutable $now = null): bool
    {
        // Seul le jour compte : l'heure ne sert à aucun chiffre, et la page Confidentialité annonce le jour.
        $today = ($now ?? new \DateTimeImmutable())->setTime(0, 0);
        $lastVisitAt = $membership->getLastVisitAt();
        if (null !== $lastVisitAt && $lastVisitAt->setTimezone($today->getTimezone())->format('Y-m-d') === $today->format('Y-m-d')) {
            return false;
        }

        $this->entityManager->createQueryBuilder()
            ->update(Membership::class, 'membership')
            ->set('membership.lastVisitAt', ':today')
            ->where('membership.id = :id')
            ->setParameter('today', $today, 'datetimetz_immutable')
            ->setParameter('id', $membership->getId())
            ->getQuery()
            ->execute();
        $membership->setLastVisitAt($today);

        return true;
    }
}
