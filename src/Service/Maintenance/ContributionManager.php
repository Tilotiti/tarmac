<?php

namespace App\Service\Maintenance;

use App\Entity\Activity;
use App\Entity\Contribution;
use App\Entity\Enum\ActivityType;
use App\Entity\SubTask;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Les écritures du temps passé sur une sous-tâche : une contribution par membre, qu'une saisie corrige.
 */
class ContributionManager
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * Enregistre la liste des contributions que le formulaire a posée sur la sous-tâche.
     * Une ligne sans membre disparaît. Deux lignes pour un même membre lèvent une exception, sans écriture.
     *
     * @throws DuplicateContributionException
     */
    public function save(SubTask $subTask, User $author): void
    {
        foreach ($subTask->getContributions()->toArray() as $contribution) {
            if ($contribution->getMembership() === null) {
                $subTask->removeContribution($contribution);
            }
        }

        $byMembership = [];
        foreach ($subTask->getContributions() as $contribution) {
            $membershipId = $contribution->getMembership()->getId();
            if (isset($byMembership[$membershipId])) {
                throw new DuplicateContributionException($contribution->getMembership());
            }
            $byMembership[$membershipId] = $contribution;
        }

        // Une ligne retirée puis rajoutée pour le même membre : la base garde l'ancienne ligne, sinon la contrainte
        // d'unicité casse l'enregistrement (Doctrine insère avant de supprimer).
        $stored = $this->entityManager->getRepository(Contribution::class)->findBy(['subTask' => $subTask]);
        foreach ($stored as $storedContribution) {
            $membershipId = $storedContribution->getMembership()->getId();
            $current = $byMembership[$membershipId] ?? null;
            if ($current === null || $current === $storedContribution) {
                continue;
            }
            $storedContribution->setTimeSpent($current->getTimeSpent());
            $subTask->removeContribution($current);
            $subTask->addContribution($storedContribution);
        }

        $activity = new Activity();
        $activity->setTask($subTask->getTask());
        $activity->setSubTask($subTask);
        $activity->setType(ActivityType::CONTRIBUTED);
        $activity->setUser($author);
        $this->entityManager->persist($activity);

        $this->entityManager->flush();
    }
}
