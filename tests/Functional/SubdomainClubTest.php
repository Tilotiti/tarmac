<?php

namespace App\Tests\Functional;

use App\Entity\Anomaly;
use App\Entity\Club;
use App\Entity\Enum\EquipmentOwner;
use App\Entity\Enum\EquipmentType;
use App\Entity\Equipment;
use App\Entity\Membership;
use App\Entity\Plan;
use App\Entity\PlanApplication;
use App\Entity\Purchase;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\User;

/**
 * Un objet d'un club ne s'ouvre et ne se modifie que depuis le sous-domaine de ce club (#71).
 *
 * Julien est gestionnaire, qualifié et pilote dans les deux clubs : seul le sous-domaine peut le refuser.
 * Chaque objet appartient à « chartres ». Depuis « beauce », chaque route répond 404.
 */
class SubdomainClubTest extends FunctionalTestCase
{
    private Club $home;
    private Club $other;
    private User $member;
    private Equipment $glider;
    private Task $task;
    private SubTask $subTask;

    protected function setUp(): void
    {
        parent::setUp();

        $this->home = $this->createClub('Planeurs de Beauce', 'beauce');
        $this->other = $this->createClub('Vol à voile de Chartres', 'chartres');
        $this->member = $this->createUser('julien@example.test');
        foreach ([$this->home, $this->other] as $club) {
            $membership = (new Membership())->setIsManager(true)->setIsInspector(true)->setIsPilote(true);
            $club->addMembership($membership);
            $this->member->addMembership($membership);
            $this->entityManager()->persist($membership);
        }

        $this->glider = (new Equipment())
            ->setName('ASK 21 « F-CHAR »')
            ->setType(EquipmentType::GLIDER)
            ->setOwner(EquipmentOwner::CLUB)
            ->setClub($this->other)
            ->setCreatedBy($this->member);
        $this->entityManager()->persist($this->glider);

        $this->task = $this->createTask('Visite annuelle');
        $this->subTask = $this->createSubTask($this->task, 'Contrôle des commandes');
        $this->entityManager()->flush();

        $this->client->loginUser($this->member);
    }

    public function testTaskController(): void
    {
        $id = $this->task->getId();

        $this->assertOnlyFromItsClub([
            ['GET', "/tasks/$id"],
            ['GET', "/tasks/$id/edit"],
            ['POST', "/tasks/$id/close"],
            ['POST', "/tasks/$id/cancel"],
            ['POST', "/tasks/$id/comment"],
            ['GET', "/tasks/$id/delete-documentation"],
            ['POST', "/tasks/$id/toggle-priority"],
        ]);
    }

    public function testSubTaskController(): void
    {
        $base = '/tasks/' . $this->task->getId() . '/subtasks';
        $id = $this->subTask->getId();

        $this->assertOnlyFromItsClub([
            ['GET', "$base/new"],
            ['GET', "$base/$id"],
            ['GET', "$base/$id/edit"],
            ['POST', "$base/$id/complete"],
            ['POST', "$base/$id/inspect/approve"],
            ['POST', "$base/$id/inspect/reject"],
            ['POST', "$base/$id/cancel"],
            ['POST', "$base/$id/reopen"],
            ['POST', "$base/$id/comment"],
            ['GET', "$base/$id/delete-documentation"],
            ['POST', "$base/$id/toggle-priority"],
        ]);
    }

    public function testSubTaskRoutesRefuseATaskIdThatIsNotTheParentTask(): void
    {
        $otherTask = $this->createTask('Pesée');
        $this->entityManager()->flush();
        $base = '/tasks/' . $otherTask->getId() . '/subtasks/' . $this->subTask->getId();

        // Depuis le bon club, mais l'URL nomme une autre tâche que celle de la sous-tâche
        $this->assertNotFound('chartres', [
            ['GET', $base],
            ['GET', "$base/edit"],
            ['POST', "$base/complete"],
            ['POST', "$base/inspect/approve"],
            ['POST', "$base/inspect/reject"],
            ['POST', "$base/cancel"],
            ['POST', "$base/reopen"],
            ['POST', "$base/comment"],
            ['GET', "$base/delete-documentation"],
            ['POST', "$base/toggle-priority"],
            ['POST', "$base/contributions/save"],
        ]);
    }

    public function testContributionController(): void
    {
        $this->assertOnlyFromItsClub([
            ['POST', '/tasks/' . $this->task->getId() . '/subtasks/' . $this->subTask->getId() . '/contributions/save'],
        ], expectedFromItsClub: 302);
    }

    public function testAnomalyController(): void
    {
        $anomaly = (new Anomaly())
            ->setClub($this->other)
            ->setEquipment($this->glider)
            ->setTitle('Verrière fêlée')
            ->setDescription('Constatée à la visite prévol.')
            ->setReportedBy($this->member);
        $this->entityManager()->persist($anomaly);
        $this->entityManager()->flush();
        $id = $anomaly->getId();

        $this->assertOnlyFromItsClub([
            ['GET', "/anomalies/$id"],
            ['GET', "/anomalies/$id/edit"],
            ['POST', "/anomalies/$id/impact"],
            ['POST', "/anomalies/$id/treat"],
            ['POST', "/anomalies/$id/ignore"],
            ['POST', "/anomalies/$id/comment"],
            ['GET', "/anomalies/$id/link"],
            ['GET', "/anomalies/$id/link/" . $this->task->getId()],
            ['POST', "/anomalies/$id/subtasks/" . $this->subTask->getId() . '/unlink'],
            ['POST', "/anomalies/$id/photos"],
            ['POST', "/anomalies/$id/photos/delete"],
        ]);
    }

    public function testPurchaseController(): void
    {
        $purchase = (new Purchase())
            ->setClub($this->other)
            ->setName('Ruban adhésif toilé')
            ->setCreatedBy($this->member);
        $this->entityManager()->persist($purchase);
        $this->entityManager()->flush();
        $id = $purchase->getId();

        $this->assertOnlyFromItsClub([
            ['GET', "/purchases/$id"],
            ['GET', "/purchases/$id/edit"],
            ['GET', "/purchases/$id/cancel"],
            ['GET', "/purchases/$id/approve"],
            ['GET', "/purchases/$id/mark-purchased"],
            ['GET', "/purchases/$id/mark-delivered"],
            ['GET', "/purchases/$id/mark-reimbursed"],
            ['POST', "/purchases/$id/comment"],
            ['GET', "/purchases/$id/delete-request-image"],
            ['GET', "/purchases/$id/delete-bill-image"],
            ['GET', "/purchases/$id/revert-status"],
        ]);
    }

    public function testPlanController(): void
    {
        $plan = $this->createPlan();
        $this->entityManager()->flush();
        $id = $plan->getId();

        $this->assertOnlyFromItsClub([
            ['GET', "/plans/$id"],
            ['GET', "/plans/$id/edit"],
            ['POST', "/plans/$id/delete"],
            ['GET', "/plans/$id/apply"],
            ['GET', "/plans/$id/export"],
            ['POST', "/plans/$id/import"],
        ]);
    }

    public function testPlanApplicationController(): void
    {
        $application = (new PlanApplication())
            ->setPlan($this->createPlan())
            ->setEquipment($this->glider)
            ->setAppliedBy($this->member);
        $this->entityManager()->persist($application);
        $this->entityManager()->flush();
        $id = $application->getId();

        $this->assertOnlyFromItsClub([
            ['GET', "/plans/applications/$id"],
            ['POST', "/plans/applications/$id/cancel"],
            ['GET', "/plans/applications/$id/print"],
        ]);
    }

    public function testSubTaskBulkController(): void
    {
        $base = '/tasks/' . $this->task->getId() . '/subtasks/bulk';
        $ids = ['subTaskIds' => [$this->subTask->getId()]];

        $this->assertNotFound('beauce', [
            ['POST', "$base/add-contribution", $ids],
            ['POST', "$base/close", $ids],
            ['POST', "$base/cancel", $ids],
            ['POST', "$base/toggle-priority", $ids],
            ['POST', "$base/reorder", $ids],
        ]);
        self::assertSame('open', $this->reloadSubTask()->getStatus());
        self::assertFalse($this->reloadSubTask()->isPriority());
    }

    public function testAnomalyBulkControllerIgnoresAnomaliesOfAnotherClub(): void
    {
        $homeGlider = (new Equipment())
            ->setName('Pégase « F-BEAU »')
            ->setType(EquipmentType::GLIDER)
            ->setOwner(EquipmentOwner::CLUB)
            ->setClub($this->home)
            ->setCreatedBy($this->member);
        $this->entityManager()->persist($homeGlider);
        $mine = $this->createAnomaly($this->home, $homeGlider);
        $theirs = $this->createAnomaly($this->other, $this->glider);
        $this->entityManager()->flush();

        // Le formulaire de la liste, envoyé avec l'anomalie de « chartres » glissée parmi celles de « beauce »
        $crawler = $this->client->request('GET', $this->url('beauce', '/anomalies'));
        $form = $crawler->filter('#bulkIgnoreAnomaliesForm')->form();
        $values = $form->getPhpValues();
        $values['anomalyIds'] = [$mine->getId(), $theirs->getId()];
        $this->client->request('POST', $form->getUri(), $values);

        self::assertResponseRedirects();
        $this->entityManager()->clear();
        self::assertTrue($this->entityManager()->find(Anomaly::class, $mine->getId())->isResolved());
        self::assertFalse($this->entityManager()->find(Anomaly::class, $theirs->getId())->isResolved());
    }

    public function testAnomalyLinkRefusesATaskOfAnotherClub(): void
    {
        $homeGlider = (new Equipment())
            ->setName('Pégase « F-BEAU »')
            ->setType(EquipmentType::GLIDER)
            ->setOwner(EquipmentOwner::CLUB)
            ->setClub($this->home)
            ->setCreatedBy($this->member);
        $this->entityManager()->persist($homeGlider);
        $anomaly = $this->createAnomaly($this->home, $homeGlider);
        $this->entityManager()->flush();

        $this->assertNotFound('beauce', [
            ['GET', '/anomalies/' . $anomaly->getId() . '/link/' . $this->task->getId()],
        ]);
    }

    public function testAdminGetsNotFoundFromAnotherClub(): void
    {
        $admin = $this->createUser('admin@example.test', admin: true);
        $this->client->loginUser($admin);
        $plan = $this->createPlan();
        $this->entityManager()->flush();

        $this->assertNotFound('beauce', [
            ['GET', '/tasks/' . $this->task->getId()],
            ['GET', '/tasks/' . $this->task->getId() . '/subtasks/' . $this->subTask->getId()],
            ['GET', '/plans/' . $plan->getId()],
        ]);

        $this->client->request('GET', $this->url('chartres', '/tasks/' . $this->task->getId()));
        self::assertResponseIsSuccessful();
    }

    /**
     * Chaque route répond 404 depuis « beauce ». La première, une lecture, s'ouvre depuis « chartres » :
     * le test prouve ainsi que l'objet existe et que Julien y a accès.
     *
     * @param list<array{string, string}> $routes
     */
    private function assertOnlyFromItsClub(array $routes, int $expectedFromItsClub = 200): void
    {
        $this->assertNotFound('beauce', $routes);

        [$method, $path] = $routes[0];
        $this->client->request($method, $this->url('chartres', $path));
        self::assertResponseStatusCodeSame($expectedFromItsClub, "$method $path depuis chartres");
    }

    /**
     * @param list<array{0: string, 1: string, 2?: array<string, mixed>}> $routes
     */
    private function assertNotFound(string $subdomain, array $routes): void
    {
        $answers = [];
        foreach ($routes as $route) {
            [$method, $path] = $route;
            $this->client->request($method, $this->url($subdomain, $path), $route[2] ?? []);
            $answers["$method $path"] = $this->client->getResponse()->getStatusCode();
        }

        self::assertSame(array_fill_keys(array_keys($answers), 404), $answers, "Depuis $subdomain");
    }

    private function url(string $subdomain, string $path): string
    {
        return 'https://' . $subdomain . '.' . static::getContainer()->getParameter('domain') . $path;
    }

    private function createTask(string $title): Task
    {
        $task = (new Task())
            ->setClub($this->other)
            ->setEquipment($this->glider)
            ->setTitle($title)
            ->setStatus('open')
            ->setCreatedBy($this->member);
        $this->entityManager()->persist($task);

        return $task;
    }

    private function createSubTask(Task $task, string $title): SubTask
    {
        $subTask = (new SubTask())->setTitle($title)->setStatus('open')->setPosition(1);
        $task->addSubTask($subTask);
        $this->entityManager()->persist($subTask);

        return $subTask;
    }

    private function createAnomaly(Club $club, Equipment $equipment): Anomaly
    {
        $anomaly = (new Anomaly())
            ->setClub($club)
            ->setEquipment($equipment)
            ->setTitle('Verrière fêlée')
            ->setDescription('Constatée à la visite prévol.')
            ->setReportedBy($this->member);
        $this->entityManager()->persist($anomaly);

        return $anomaly;
    }

    private function reloadSubTask(): SubTask
    {
        $this->entityManager()->clear();

        return $this->entityManager()->find(SubTask::class, $this->subTask->getId());
    }

    private function createPlan(): Plan
    {
        $plan = (new Plan())
            ->setClub($this->other)
            ->setName('Visite annuelle planeur')
            ->setEquipmentType(EquipmentType::GLIDER)
            ->setCreatedBy($this->member);
        $this->entityManager()->persist($plan);

        return $plan;
    }
}
