<?php

namespace App\Service\Guide\Seed;

use App\Entity\Anomaly;
use App\Entity\Club;
use App\Entity\Contribution;
use App\Entity\Enum\AnomalyImpact;
use App\Entity\Enum\AnomalyResolution;
use App\Entity\Enum\PurchaseStatus;
use App\Entity\Equipment;
use App\Entity\Membership;
use App\Entity\Purchase;
use App\Entity\Specialisation;
use App\Entity\SubTask;
use App\Entity\User;
use App\Service\InvitationService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Ce que le club de démo n'a pas et que les captures du guide montrent : spécialisations, sous-tâches clôturées ou à
 * inspecter, contributions, anomalies, achats et une invitation en attente. Tout est déterministe : deux passages
 * donnent les mêmes écrans, à la date près.
 */
class GuideSeed
{
    public const INVITATION_EMAIL = 'nouveau.membre@example.org';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly InvitationService $invitations,
    ) {
    }

    public function write(Club $club): void
    {
        $users = $this->users();
        $equipments = $this->entityManager->getRepository(Equipment::class)->findBy(['club' => $club], ['id' => 'ASC']);
        $subTasks = $this->entityManager->getRepository(SubTask::class)->createQueryBuilder('subtask')
            ->join('subtask.task', 'task')
            ->where('task.club = :club')
            ->setParameter('club', $club)
            ->orderBy('subtask.id', 'ASC')
            ->getQuery()
            ->getResult();

        $this->specialisations($club, $subTasks);
        $this->progress($subTasks, $users);
        $this->contributions($club, $subTasks, $users['user']);
        $this->anomalies($club, $equipments, $subTasks, $users);
        $this->purchases($club, $users);
        $this->entityManager->flush();

        $this->invitations->createInvitation($club, [
            'email' => self::INVITATION_EMAIL,
            'firstname' => 'Camille',
            'lastname' => 'Rivière',
            'isPilote' => true,
        ]);
    }

    /** @return array<string, User> */
    private function users(): array
    {
        $repository = $this->entityManager->getRepository(User::class);

        return [
            'manager' => $repository->findOneBy(['email' => 'contact+manager@tarmac.club']),
            'inspector' => $repository->findOneBy(['email' => 'contact+inspector@tarmac.club']),
            'user' => $repository->findOneBy(['email' => 'contact+user@tarmac.club']),
        ];
    }

    /** @param list<SubTask> $subTasks */
    private function specialisations(Club $club, array $subTasks): void
    {
        $specialisations = [];
        foreach ([
            'Mécanique' => 'Commandes de vol, train, freins.',
            'Structure' => 'Entoilage, composite, bois.',
            'Avionique' => 'Instruments, radio, transpondeur.',
        ] as $name => $description) {
            $specialisation = (new Specialisation())->setClub($club)->setName($name)->setDescription($description);
            $this->entityManager->persist($specialisation);
            $specialisations[] = $specialisation;
        }

        foreach ($subTasks as $index => $subTask) {
            if (0 !== $index % 4) {
                $subTask->addSpecialisation($specialisations[$index % 3]);
            }
        }
    }

    /**
     * Une sous-tâche sur trois est clôturée, une sur sept attend l'inspection d'un qualifié.
     *
     * @param list<SubTask>       $subTasks
     * @param array<string, User> $users
     */
    private function progress(array $subTasks, array $users): void
    {
        foreach ($subTasks as $index => $subTask) {
            if (0 === $index % 3) {
                $subTask->setStatus('closed');
                $subTask->setDoneBy($users['user']);
                $subTask->setDoneAt(new \DateTimeImmutable(sprintf('-%d days', 3 + $index)));
                $subTask->setCompletedBy($users['user']);
            } elseif (0 === $index % 7) {
                $subTask->setStatus('done');
                $subTask->setRequiresInspection(true);
                $subTask->setDoneBy($users['user']);
                $subTask->setDoneAt(new \DateTimeImmutable('-1 day'));
            }
        }
    }

    /** @param list<SubTask> $subTasks */
    private function contributions(Club $club, array $subTasks, User $user): void
    {
        $membership = $this->entityManager->getRepository(Membership::class)->findOneBy(['club' => $club, 'user' => $user]);

        foreach ($subTasks as $index => $subTask) {
            if (0 !== $index % 3) {
                continue;
            }
            $contribution = (new Contribution())
                ->setSubTask($subTask)
                ->setMembership($membership)
                ->setTimeSpent((string) (0.5 + ($index % 5) * 0.75))
                ->setCreatedAt(new \DateTimeImmutable(sprintf('-%d days', 3 + $index)));
            $this->entityManager->persist($contribution);
        }
    }

    /**
     * @param list<Equipment>     $equipments
     * @param list<SubTask>       $subTasks
     * @param array<string, User> $users
     */
    private function anomalies(Club $club, array $equipments, array $subTasks, array $users): void
    {
        $grounded = (new Anomaly())
            ->setClub($club)
            ->setEquipment($equipments[0])
            ->setTitle('Jeu dans la commande de profondeur')
            ->setDescription('Au contrôle prévol, le manche bouge d\'un centimètre avant que la gouverne ne réponde.')
            ->setImpact(AnomalyImpact::GROUNDED)
            ->setReportedBy($users['user'])
            ->setCreatedBy($users['user'])
            ->setReportedAt(new \DateTimeImmutable('-2 days'));
        $grounded->addSubTask($subTasks[1]);

        $normal = (new Anomaly())
            ->setClub($club)
            ->setEquipment($equipments[1])
            ->setTitle('Verrière rayée côté gauche')
            ->setDescription('Rayure de dix centimètres, hors du champ de vision du pilote.')
            ->setImpact(AnomalyImpact::NORMAL)
            ->setReportedBy($users['inspector'])
            ->setCreatedBy($users['inspector'])
            ->setReportedAt(new \DateTimeImmutable('-5 days'));

        $treated = (new Anomaly())
            ->setClub($club)
            ->setEquipment($equipments[0])
            ->setTitle('Pneu de roulette de queue usé')
            ->setDescription('La bande de roulement laisse voir la toile.')
            ->setImpact(AnomalyImpact::NORMAL)
            ->setReportedBy($users['user'])
            ->setCreatedBy($users['user'])
            ->setReportedAt(new \DateTimeImmutable('-20 days'))
            ->setResolution(AnomalyResolution::TREATED)
            ->setResolvedBy($users['manager'])
            ->setResolvedAt(new \DateTimeImmutable('-12 days'));

        foreach ([$grounded, $normal, $treated] as $anomaly) {
            $this->entityManager->persist($anomaly);
        }
    }

    /** @param array<string, User> $users */
    private function purchases(Club $club, array $users): void
    {
        $requested = (new Purchase())
            ->setClub($club)
            ->setName('Pneu de roulette de queue')
            ->setQuantity(2)
            ->setDescription('Modèle 200x50, pour l\'ASK 21.')
            ->setStatus(PurchaseStatus::PENDING_APPROVAL)
            ->setCreatedBy($users['user'])
            ->setCreatedAt(new \DateTimeImmutable('-3 days'));

        $approved = (new Purchase())
            ->setClub($club)
            ->setName('Graisse pour charnières')
            ->setQuantity(1)
            ->setStatus(PurchaseStatus::APPROVED)
            ->setCreatedBy($users['inspector'])
            ->setCreatedAt(new \DateTimeImmutable('-8 days'))
            ->setApprovedBy($users['manager'])
            ->setApprovedAt(new \DateTimeImmutable('-7 days'));

        $purchased = (new Purchase())
            ->setClub($club)
            ->setName('Batterie 12 V 7 Ah')
            ->setQuantity(1)
            ->setStatus(PurchaseStatus::PURCHASED)
            ->setCreatedBy($users['user'])
            ->setCreatedAt(new \DateTimeImmutable('-15 days'))
            ->setApprovedBy($users['manager'])
            ->setApprovedAt(new \DateTimeImmutable('-14 days'))
            ->setPurchasedBy($users['manager'])
            ->setPurchasedAt(new \DateTimeImmutable('-10 days'))
            ->setExpectedDeliveryDate(new \DateTimeImmutable('+4 days'));

        foreach ([$requested, $approved, $purchased] as $purchase) {
            $this->entityManager->persist($purchase);
        }
    }
}
