<?php

namespace App\Tests\Functional;

use App\Entity\Club;
use App\Entity\Enum\EquipmentOwner;
use App\Entity\Enum\EquipmentType;
use App\Entity\Equipment;
use App\Entity\Membership;
use App\Entity\Plan;
use App\Entity\PlanApplication;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\User;

class WorkCardTest extends FunctionalTestCase
{
    private User $manager;
    private Club $club;
    private Equipment $glider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = $this->createUser('gestionnaire@example.test');
        $this->club = $this->createClub('Planeurs de Beauce', 'beauce');
        $membership = (new Membership())->setUser($this->manager)->setClub($this->club)->setIsManager(true);
        $this->club->addMembership($membership);
        $this->manager->addMembership($membership);

        $this->glider = (new Equipment())
            ->setName('F-CJKL')
            ->setType(EquipmentType::GLIDER)
            ->setOwner(EquipmentOwner::CLUB)
            ->setClub($this->club)
            ->setCreatedBy($this->manager);
        $this->entityManager()->persist($this->glider);
        $this->entityManager()->flush();

        $this->client->loginUser($this->manager);
    }

    public function testEquipmentPageOffersTheCurrentPlan(): void
    {
        $done = $this->apply('Avant démontage', '2026-01-01', 'closed');
        $late = $this->apply('Visite annuelle', '2027-02-28', 'open');
        $current = $this->apply('Harnais', '2026-12-31', 'open');
        $undated = $this->apply('Sans échéance', null, 'open');

        $this->client->request('GET', $this->url('/equipments/' . $this->glider->getId()));

        $this->assertOffersWorkCard($current);
    }

    public function testEquipmentPageHidesTheButtonWhenNoPlanHasWorkLeft(): void
    {
        $this->apply('Avant démontage', '2026-01-01', 'closed');

        $this->client->request('GET', $this->url('/equipments/' . $this->glider->getId()));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('a[href*="/print?orientation="]');
    }

    public function testTaskAndSubTaskPagesOfferTheCardOfTheirPlan(): void
    {
        $application = $this->apply('Visite annuelle', '2027-02-28', 'open');
        $task = $application->getTasks()->first();
        $subTask = $task->getSubTasks()->first();

        $this->client->request('GET', $this->url('/tasks/' . $task->getId()));
        $this->assertOffersWorkCard($application);

        $this->client->request('GET', $this->url('/tasks/' . $task->getId() . '/subtasks/' . $subTask->getId()));
        $this->assertOffersWorkCard($application);
    }

    public function testTaskOutsideAPlanHasNoButton(): void
    {
        $task = $this->task('Réparation', 'open');
        $this->entityManager()->flush();
        $subTask = $task->getSubTasks()->first();

        foreach (['', '/subtasks/' . $subTask->getId()] as $suffix) {
            $this->client->request('GET', $this->url('/tasks/' . $task->getId() . $suffix));
            $this->assertResponseIsSuccessful();
            $this->assertSelectorNotExists('a[href*="/print?orientation="]');
        }
    }

    public function testOrientationFollowsTheChoiceAndDefaultsToLandscape(): void
    {
        $application = $this->apply('Visite annuelle', '2027-02-28', 'open');
        $url = $this->url('/plans/applications/' . $application->getId() . '/print?preview=1');

        foreach (['&orientation=portrait' => 'portrait', '&orientation=landscape' => 'landscape', '' => 'landscape', '&orientation=%7Dbody%7B' => 'landscape'] as $query => $expected) {
            $this->client->request('GET', $url . $query);
            $this->assertStringContainsString('size: A4 ' . $expected . ';', $this->client->getResponse()->getContent());
        }

        $this->client->request('GET', $this->url('/plans/applications/' . $application->getId() . '/print?orientation=portrait'));
        $this->assertResponseHeaderSame('Content-Type', 'application/pdf');
        // A4 portrait en points : la largeur vient avant la hauteur.
        $this->assertMatchesRegularExpression('#/MediaBox \[0\.000 0\.000 595\.280 841\.890\]#', $this->client->getResponse()->getContent());
    }

    private function assertOffersWorkCard(PlanApplication $application): void
    {
        $this->assertResponseIsSuccessful();
        foreach (['landscape', 'portrait'] as $orientation) {
            $this->assertSelectorExists(sprintf('a[href$="/plans/applications/%d/print?orientation=%s"]', $application->getId(), $orientation));
        }
        $this->assertSelectorCount(2, 'a[href*="/print?orientation="]');
    }

    private function apply(string $name, ?string $dueAt, string $taskStatus): PlanApplication
    {
        $plan = (new Plan())
            ->setName($name)
            ->setEquipmentType(EquipmentType::GLIDER)
            ->setClub($this->club)
            ->setCreatedBy($this->manager);
        $this->entityManager()->persist($plan);

        $application = (new PlanApplication())
            ->setPlan($plan)
            ->setEquipment($this->glider)
            ->setAppliedBy($this->manager)
            ->setDueAt($dueAt ? new \DateTimeImmutable($dueAt) : null);
        $this->entityManager()->persist($application);
        $application->addTask($this->task($name, $taskStatus));
        $this->entityManager()->flush();

        return $application;
    }

    private function task(string $title, string $status): Task
    {
        $task = (new Task())
            ->setClub($this->club)
            ->setEquipment($this->glider)
            ->setTitle($title)
            ->setStatus($status)
            ->setCreatedBy($this->manager);
        $this->entityManager()->persist($task);

        $subTask = (new SubTask())->setTitle('Contrôle des pneus')->setStatus('open')->setPosition(1);
        $task->addSubTask($subTask);
        $this->entityManager()->persist($subTask);

        return $task;
    }

    private function url(string $path): string
    {
        return 'https://beauce.' . static::getContainer()->getParameter('domain') . $path;
    }
}
