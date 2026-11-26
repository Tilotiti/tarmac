<?php

namespace App\Tests\Functional;

use App\Entity\Club;
use App\Entity\Enum\EquipmentOwner;
use App\Entity\Enum\EquipmentType;
use App\Entity\Equipment;
use App\Entity\Membership;
use App\Entity\Task;
use App\Entity\User;

class TaskCreationTest extends FunctionalTestCase
{
    private string $host;
    private Club $club;

    /**
     * Un membre simple (ni gestionnaire, ni pilote) et le hangar du club.
     */
    private function scenario(): void
    {
        $member = $this->createUser('member@example.test');
        $this->club = $this->createClub('Planeurs de Beauce', 'beauce');
        $membership = new Membership();
        $this->club->addMembership($membership);
        $member->addMembership($membership);

        $hangar = (new Equipment())
            ->setName('Hangar club')
            ->setType(EquipmentType::FACILITY)
            ->setOwner(EquipmentOwner::CLUB)
            ->setClub($this->club)
            ->setCreatedBy($member);
        $this->entityManager()->persist($hangar);
        $this->entityManager()->flush();

        $this->client->loginUser($member);
        $this->host = 'https://beauce.' . static::getContainer()->getParameter('domain');
    }

    /**
     * @return array<string, mixed>
     */
    private function filledForm(): array
    {
        $crawler = $this->client->request('GET', $this->host . '/tasks/new');
        $this->assertResponseIsSuccessful();
        $values = $crawler->selectButton('Enregistrer')->form()->getPhpValues();
        $values['task']['title'] = 'Mise hors gel du circuit d\'eau';

        return $values;
    }

    private function countTasks(): int
    {
        return $this->entityManager()->getRepository(Task::class)->count(['club' => $this->club->getId()]);
    }

    public function testATaskWithOneSubTaskIsCreated(): void
    {
        $this->scenario();

        $values = $this->filledForm();
        $values['task']['subTasks'][0]['title'] = 'Purger le circuit';
        $this->client->request('POST', $this->host . '/tasks/new', $values);

        $this->assertResponseRedirects();
        $this->assertSame(1, $this->countTasks());
    }

    /**
     * Le membre supprime le bloc de sous-tâche vide puis enregistre :
     * rien n'est créé, et la page doit le dire.
     */
    public function testATaskWithoutSubTaskIsRefusedWithAVisibleError(): void
    {
        $this->scenario();

        $values = $this->filledForm();
        unset($values['task']['subTasks']);
        $this->client->request('POST', $this->host . '/tasks/new', $values);

        $this->assertSame(0, $this->countTasks());
        $this->assertSelectorCount(1, 'form .alert-danger');
        $this->assertSelectorTextContains('form .alert-danger', 'Au moins une sous-tâche est requise');
    }
}
