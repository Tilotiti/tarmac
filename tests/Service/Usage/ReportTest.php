<?php

namespace App\Tests\Service\Usage;

use App\Entity\Club;
use App\Entity\Enum\EquipmentOwner;
use App\Entity\Enum\EquipmentType;
use App\Entity\Equipment;
use App\Entity\Invitation;
use App\Entity\Membership;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\User;
use App\Service\Usage\ClubState;
use App\Service\Usage\ClubSummary;
use App\Service\Usage\Feature;
use App\Service\Usage\Period;
use App\Service\Usage\Report;
use App\Tests\Functional\FunctionalTestCase;

class ReportTest extends FunctionalTestCase
{
    private \DateTimeImmutable $now;
    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->now = new \DateTimeImmutable();
        $this->member = $this->createUser('membre@example.test');

        $alpha = $this->createClub('Alpha', 'alpha');
        $this->doneSubTasks($alpha, 2, 5);

        $bravo = $this->createClub('Bravo', 'bravo');
        $this->doneSubTasks($bravo, 3, 45);
        $this->doneSubTasks($bravo, 1, 3);

        $charlie = $this->createClub('Charlie', 'charlie');
        $this->doneSubTasks($charlie, 1, 100);
        $this->join($charlie)->setLastVisitAt($this->daysAgo(2));

        $delta = $this->createClub('Delta', 'delta');
        $this->doneSubTasks($delta, 1, 100);
        $this->join($delta)->setLastVisitAt($this->daysAgo(40));

        $echo = $this->createClub('Echo', 'echo');
        $invitation = (new Invitation())->setEmail('pilote@example.test')->setClub($echo)->setToken('jeton-echo')->setCreatedAt($this->daysAgo(40));
        $this->entityManager()->persist($invitation);

        $demo = $this->createClub('Club de démonstration', 'demo');
        $this->doneSubTasks($demo, 5, 1);
        $this->join($demo)->setLastVisitAt($this->daysAgo(1));

        $this->entityManager()->flush();
    }

    public function testClubsCarryTheirCountsAndState(): void
    {
        $clubs = $this->clubs();

        self::assertSame(['bravo', 'alpha', 'echo', 'charlie', 'delta'], array_keys($clubs));

        self::assertSame(ClubState::Active, $clubs['alpha']->state);
        self::assertSame(2, $clubs['alpha']->actions);
        self::assertSame(2, $clubs['alpha']->doneSubTasks);
        self::assertSame([['feature' => Feature::Maintenance, 'actions' => 2]], $clubs['alpha']->features);
        self::assertSame(1, $clubs['alpha']->equipments);
        self::assertNull($clubs['alpha']->lastVisitAt);

        self::assertSame(ClubState::Declining, $clubs['bravo']->state);
        self::assertSame(1, $clubs['bravo']->actions);
        self::assertSame(ClubState::ReadOnly, $clubs['charlie']->state);
        self::assertSame(1, $clubs['charlie']->members);
        self::assertSame(ClubState::Dormant, $clubs['delta']->state);
        self::assertSame(ClubState::NeverStarted, $clubs['echo']->state);
        self::assertSame([], $clubs['echo']->features);
    }

    public function testOverviewLeavesTheDemoClubOut(): void
    {
        self::assertSame(
            ['activeClubs7' => 2, 'activeClubs30' => 2, 'actingMembers' => 1, 'visitingMembers' => 1],
            $this->report()->overview(),
        );
    }

    public function testFeaturesCountClubsAndActions(): void
    {
        $features = $this->report()->features();

        self::assertSame(Feature::Maintenance, $features[0]['feature']);
        self::assertSame(2, $features[0]['clubs']);
        self::assertSame(3, $features[0]['actions']);
        self::assertCount(count(Feature::cases()), $features);
    }

    public function testHistoryOfAllClubsLeavesTheDemoClubOut(): void
    {
        $weeks = $this->report()->history(null, Period::Week);

        self::assertCount(Period::COUNT, $weeks['periods']);
        self::assertSame($this->now->modify('monday this week')->format('Y-m-d'), end($weeks['periods'])->format('Y-m-d'));
        // Alpha 2, Bravo 3 + 1, l'invitation d'Echo : Charlie et Delta tombent avant, le club de démonstration ne compte pas.
        self::assertSame(7, array_sum($weeks['totals']));
        self::assertSame([Feature::Maintenance, Feature::Invitation], array_column($weeks['rows'], 'feature'));
    }

    public function testHistoryCountsAClubActionsByFeatureAndPeriod(): void
    {
        $bravo = $this->entityManager()->getRepository(Club::class)->findOneBy(['subdomain' => 'bravo']);

        $weeks = $this->report()->history($bravo->getId(), Period::Week);
        self::assertCount(Period::COUNT, $weeks['periods']);
        self::assertSame(Feature::Maintenance, $weeks['rows'][0]['feature']);
        self::assertCount(1, $weeks['rows']);
        self::assertSame(4, $weeks['rows'][0]['total']);
        self::assertSame(4, array_sum($weeks['totals']));

        $months = $this->report()->history($bravo->getId(), Period::Month);
        self::assertSame($this->now->format('Y-m-01'), end($months['periods'])->format('Y-m-d'));
        self::assertSame(4, $months['rows'][0]['total']);
    }

    public function testClubPageShowsTheHistory(): void
    {
        $bravo = $this->entityManager()->getRepository(Club::class)->findOneBy(['subdomain' => 'bravo']);
        $this->client->loginUser($this->createUser('admin@example.test', admin: true));

        $this->client->request('GET', $this->www('/admin/clubs/' . $bravo->getId() . '?period=month'));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.tarmac-usage-history tbody', 'Maintenance');
        $this->assertSelectorTextContains('.btn-group [aria-current]', '12 mois');
    }

    public function testDisabledClubStaysInTheListButLeavesTheOverview(): void
    {
        $this->entityManager()->getRepository(Club::class)->findOneBy(['subdomain' => 'alpha'])->setActive(false);
        $this->entityManager()->flush();

        self::assertFalse($this->clubs()['alpha']->enabled);
        self::assertSame(1, $this->report()->overview()['activeClubs30']);
    }

    public function testStateRules(): void
    {
        self::assertSame(ClubState::NeverStarted, ClubState::of(started: false, actions: 10, previousActions: 0, visited: true));
        self::assertSame(ClubState::Active, ClubState::of(started: true, actions: 5, previousActions: 10, visited: false));
        self::assertSame(ClubState::Declining, ClubState::of(started: true, actions: 4, previousActions: 10, visited: false));
        self::assertSame(ClubState::ReadOnly, ClubState::of(started: true, actions: 0, previousActions: 10, visited: true));
        self::assertSame(ClubState::Dormant, ClubState::of(started: true, actions: 0, previousActions: 0, visited: false));
    }

    public function testDashboardShowsTheReport(): void
    {
        $this->client->loginUser($this->createUser('admin@example.test', admin: true));

        $this->client->request('GET', $this->www('/admin'));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'En baisse');
        $this->assertSelectorExists('.tarmac-usage-chart__segment');
        $this->assertSelectorTextNotContains('body', 'Club de démonstration');
    }

    /**
     * @return array<string, ClubSummary>
     */
    private function clubs(): array
    {
        $clubs = [];
        foreach ($this->report()->clubs() as $club) {
            $clubs[$club->subdomain] = $club;
        }

        return $clubs;
    }

    private function report(): Report
    {
        return new Report($this->entityManager()->getConnection(), $this->now);
    }

    private function join(Club $club): Membership
    {
        $membership = (new Membership())->setUser($this->member)->setClub($club);
        $this->entityManager()->persist($membership);

        return $membership;
    }

    private function doneSubTasks(Club $club, int $count, int $daysAgo): void
    {
        $equipment = $club->getEquipments()->first() ?: null;
        if (null === $equipment) {
            $equipment = (new Equipment())->setName('F-' . strtoupper($club->getSubdomain()))->setType(EquipmentType::GLIDER)->setOwner(EquipmentOwner::CLUB)->setClub($club);
            $club->getEquipments()->add($equipment);
            $this->entityManager()->persist($equipment);
        }
        $task = (new Task())->setClub($club)->setEquipment($equipment)->setTitle('Visite')->setCreatedBy($this->member);
        $this->entityManager()->persist($task);
        for ($i = 0; $i < $count; ++$i) {
            $subTask = (new SubTask())->setTask($task)->setTitle('Contrôle ' . $i)->setDoneBy($this->member)->setDoneAt($this->daysAgo($daysAgo));
            $this->entityManager()->persist($subTask);
        }
    }

    private function daysAgo(int $days): \DateTimeImmutable
    {
        return $this->now->modify(sprintf('-%d days', $days));
    }
}
