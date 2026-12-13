<?php

namespace App\Tests\Service\Membership;

use App\Entity\Membership;
use App\Service\Membership\MembershipManager;
use App\Tests\Functional\FunctionalTestCase;

class MembershipManagerTest extends FunctionalTestCase
{
    public function testFirstVisitIsStored(): void
    {
        $membership = $this->membership();
        $now = new \DateTimeImmutable('2026-12-13 09:00');

        self::assertTrue($this->manager()->markVisit($membership, $now));

        self::assertEquals($now, $this->reload($membership)->getLastVisitAt());
    }

    public function testSecondVisitTheSameDayWritesNothing(): void
    {
        $membership = $this->membership();
        $this->manager()->markVisit($membership, new \DateTimeImmutable('2026-12-13 09:00'));

        self::assertFalse($this->manager()->markVisit($membership, new \DateTimeImmutable('2026-12-13 18:30')));

        self::assertEquals(new \DateTimeImmutable('2026-12-13 09:00'), $this->reload($membership)->getLastVisitAt());
    }

    public function testVisitTheNextDayIsStored(): void
    {
        $membership = $this->membership();
        $this->manager()->markVisit($membership, new \DateTimeImmutable('2026-12-13 23:50'));

        self::assertTrue($this->manager()->markVisit($membership, new \DateTimeImmutable('2026-12-14 00:10')));

        self::assertEquals(new \DateTimeImmutable('2026-12-14 00:10'), $this->reload($membership)->getLastVisitAt());
    }

    public function testClubPageStoresTheVisitOncePerDay(): void
    {
        $membership = $this->membership();
        $base = 'https://beauce.' . static::getContainer()->getParameter('domain');
        $this->client->loginUser($membership->getUser());

        $this->client->request('GET', $base . '/tasks');
        $this->assertResponseIsSuccessful();
        $first = $this->reload($membership)->getLastVisitAt();
        self::assertNotNull($first);
        self::assertEqualsWithDelta(time(), $first->getTimestamp(), 5);

        $this->entityManager()->getConnection()->executeStatement(
            'UPDATE membership SET last_visit_at = :morning WHERE id = :id',
            ['morning' => (new \DateTimeImmutable('today 00:01'))->format('Y-m-d H:i:sP'), 'id' => $membership->getId()],
        );
        $this->client->request('GET', $base . '/anomalies');
        $this->assertResponseIsSuccessful();

        self::assertSame('00:01', $this->reload($membership)->getLastVisitAt()->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('H:i'));
    }

    public function testWwwPageStoresNoVisit(): void
    {
        $membership = $this->membership();
        $this->client->loginUser($membership->getUser());

        $this->client->request('GET', $this->www('/news'));

        self::assertNull($this->reload($membership)->getLastVisitAt());
    }

    private function membership(): Membership
    {
        $user = $this->createUser('membre@example.test');
        $club = $this->createClub('Planeurs de Beauce', 'beauce');
        $membership = (new Membership())->setUser($user)->setClub($club);
        $club->addMembership($membership);
        $user->addMembership($membership);
        $this->entityManager()->flush();

        return $membership;
    }

    private function reload(Membership $membership): Membership
    {
        $id = $membership->getId();
        $this->entityManager()->clear();

        return $this->entityManager()->find(Membership::class, $id);
    }

    private function manager(): MembershipManager
    {
        return static::getContainer()->get(MembershipManager::class);
    }
}
