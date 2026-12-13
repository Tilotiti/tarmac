<?php

namespace App\Tests\Functional;

use App\Entity\Enum\EquipmentOwner;
use App\Entity\Enum\EquipmentType;
use App\Entity\Equipment;
use App\Entity\Membership;
use App\Entity\SubTask;
use App\Entity\Task;

class SubTaskCompletionTest extends FunctionalTestCase
{
    /**
     * Une ligne de contribution envoyée sans membre ne doit pas atteindre la base
     * (alerte de prod du 27/11/2026 : violation NOT NULL sur contribution.membership_id).
     */
    public function testContributionRowWithoutMemberIsDiscarded(): void
    {
        $manager = $this->createUser('manager@example.test');
        $club = $this->createClub('Planeurs de Beauce', 'beauce');
        $membership = (new Membership())->setIsManager(true)->setIsPilote(true);
        $club->addMembership($membership);
        $manager->addMembership($membership);

        $glider = (new Equipment())
            ->setName('F-CJKL')
            ->setType(EquipmentType::GLIDER)
            ->setOwner(EquipmentOwner::CLUB)
            ->setClub($club)
            ->setCreatedBy($manager);
        $this->entityManager()->persist($glider);

        $task = new Task();
        $task->setClub($club);
        $task->setEquipment($glider);
        $task->setTitle('Visite annuelle 2026');
        $task->setStatus('open');
        $task->setCreatedBy($manager);
        $this->entityManager()->persist($task);

        $subTask = new SubTask();
        $subTask->setTitle('Contrôle des pneus');
        $subTask->setStatus('open');
        $subTask->setPosition(1);
        $task->addSubTask($subTask);
        $this->entityManager()->persist($subTask);
        $this->entityManager()->flush();

        $this->client->loginUser($manager);
        $url = 'https://beauce.' . static::getContainer()->getParameter('domain')
            . '/tasks/' . $task->getId() . '/subtasks/' . $subTask->getId();

        $crawler = $this->client->request('GET', $url);
        $form = $crawler->selectButton('Clôturer la sous-tâche')->form();
        $values = $form->getPhpValues();
        $values[$form->getName()]['contributions'][0] = [
            'membership' => '',
            'timeSpent' => ['hours' => '1', 'minutes' => '0'],
        ];
        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseRedirects();

        $subTask = $this->entityManager()->find(SubTask::class, $subTask->getId());
        self::assertTrue($subTask->isDone());
        // La ligne orpheline disparaît ; la règle habituelle crée 1 h pour la personne qui a fait la sous-tâche
        self::assertCount(1, $subTask->getContributions());
        self::assertSame($manager->getId(), $subTask->getContributions()->first()->getMembership()->getUser()->getId());
    }
}
