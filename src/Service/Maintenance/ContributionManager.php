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

        $this->reattachStored($subTask);

        $activity = new Activity();
        $activity->setTask($subTask->getTask());
        $activity->setSubTask($subTask);
        $activity->setType(ActivityType::CONTRIBUTED);
        $activity->setUser($author);
        $this->entityManager->persist($activity);

        $this->entityManager->flush();
    }

    /**
     * Une ligne retirée puis rajoutée pour le même membre : la sous-tâche reprend la contribution déjà en base, avec le
     * nouveau temps. Sinon Doctrine insère la nouvelle ligne avant de supprimer l'ancienne, et la contrainte d'unicité
     * casse l'enregistrement. La liste doit déjà compter une ligne au plus par membre.
     */
    public function reattachStored(SubTask $subTask): void
    {
        $byMembership = [];
        foreach ($subTask->getContributions() as $contribution) {
            $byMembership[$contribution->getMembership()->getId()] = $contribution;
        }

        $stored = $this->entityManager->getRepository(Contribution::class)->findBy(['subTask' => $subTask]);
        foreach ($stored as $storedContribution) {
            $current = $byMembership[$storedContribution->getMembership()->getId()] ?? null;
            if ($current === null || $current === $storedContribution) {
                continue;
            }
            $storedContribution->setTimeSpent($current->getTimeSpent());
            $subTask->removeContribution($current);
            $subTask->addContribution($storedContribution);
        }
    }
}
