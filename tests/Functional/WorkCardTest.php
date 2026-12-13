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
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;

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

    public function testCardPrintsTheSignaturesKnownToTarmacAndLeavesABoxForTheOthers(): void
    {
        $application = $this->apply('Visite annuelle', '2027-02-28', 'open');
        $task = $application->getTasks()->first();
        $task->setDescription('Travaux sur le train');

        // Sous-tâche critique réalisée dans Tarmac, pas encore validée : une case remplie, une case à signer.
        $critical = (new SubTask())->setTitle('Freinage de la roue')->setStatus('done')->setPosition(2)
            ->setRequiresInspection(true)
            ->setDoneBy($this->manager)
            ->setDoneAt(new \DateTimeImmutable('2026-12-01 10:30'));
        $task->addSubTask($critical);
        $this->entityManager()->persist($critical);
        $this->entityManager()->flush();

        foreach (['portrait', 'landscape'] as $orientation) {
            $crawler = $this->client->request('GET', $this->url('/plans/applications/' . $application->getId() . '/print?preview=1&orientation=' . $orientation));
            $this->assertResponseIsSuccessful();

            $this->assertSelectorTextContains('#header', 'F-CJKL');
            $this->assertSelectorTextContains('#header', '1 sous-tâche réalisée sur 2');
            $this->assertSelectorTextContains('.task-band', 'Travaux sur le train');

            $rows = $crawler->filter('tr.subtask');
            $this->assertCount(2, $rows, $orientation);

            // « Contrôle des pneus » : ni critique ni réalisée, une seule case vide.
            $this->assertCount(0, $rows->eq(0)->filter('.tc-badge'), $orientation);
            $this->assertCount(1, $rows->eq(0)->filter('.va-box'), $orientation);
            $this->assertCount(1, $rows->eq(0)->filter('.signature-box'), $orientation);
            $this->assertCount(0, $rows->eq(0)->filter('.signature-box-filled'), $orientation);

            $this->assertCount(1, $rows->eq(1)->filter('.tc-badge'), $orientation);
            $this->assertCount(1, $rows->eq(1)->filter('.va-done'), $orientation);
            $this->assertCount(2, $rows->eq(1)->filter('.signature-box'), $orientation);
            $this->assertCount(1, $rows->eq(1)->filter('.signature-box-filled'), $orientation);
            $this->assertStringContainsString($this->manager->getFullname(), $rows->eq(1)->filter('.signature-box-filled')->text());
            $this->assertStringContainsString('01/12/2026 à 10:30', $rows->eq(1)->filter('.signature-box-filled')->text());
        }
    }

    public function testEveryPageHeaderCarriesAQrCodeToTheAppliedPlan(): void
    {
        $application = $this->apply('Visite annuelle', '2027-02-28', 'open');
        $expected = (new PngWriter())->write(new QrCode($this->url('/plans/applications/' . $application->getId()), size: 300, margin: 0))->getDataUri();

        $crawler = $this->client->request('GET', $this->url('/plans/applications/' . $application->getId() . '/print?preview=1'));

        $this->assertSame($expected, $crawler->filter('#header .header-qr img')->attr('src'));
    }

    public function testEachTaskBandStaysWithItsFirstSubTask(): void
    {
        $application = $this->apply('Visite annuelle', '2027-02-28', 'open');

        $this->client->request('GET', $this->url('/plans/applications/' . $application->getId() . '/print?preview=1'));

        // dompdf lit cette règle pour ne pas laisser un bandeau seul en bas de page.
        $this->assertMatchesRegularExpression('#\.task-band \{\s*page-break-after: avoid;#', $this->client->getResponse()->getContent());
        $this->assertSelectorCount(1, 'table.task > thead > tr.task-band');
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
