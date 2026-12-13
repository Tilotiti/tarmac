<?php

namespace App\Tests\Functional;

use App\Entity\Membership;
use App\Entity\User;

/**
 * L'entrée « Mes clubs » du menu du compte, dans chaque espace.
 */
class UserMenuTest extends FunctionalTestCase
{
    public function testMemberOfOneClubAlwaysHasTheEntry(): void
    {
        $this->client->loginUser($this->memberOfClub());

        foreach ([$this->club('/'), $this->www('/profile'), $this->www('/news')] as $url) {
            $this->client->request('GET', $url);
            $this->assertEntry($url);
            $this->assertSelectorNotExists('.tarmac-my-clubs-link.active', $url);
        }
    }

    public function testMemberOfOneClubSeesMyClubs(): void
    {
        $this->client->loginUser($this->memberOfClub());

        $this->client->request('GET', $this->www('/clubs'));
        $this->assertEntry('/clubs');
        $this->assertSelectorTextContains('.page-body', 'Beauce');
    }

    public function testAdminSpaceHasTheEntry(): void
    {
        $this->client->loginUser($this->memberOfClub(admin: true));

        $this->client->request('GET', $this->www('/admin'));
        $this->assertEntry('/admin');
    }

    public function testEntryIsActiveOnMyClubs(): void
    {
        $this->client->loginUser($this->memberOfClub(admin: true));

        $this->client->request('GET', $this->www('/clubs'));
        $this->assertEntry('/clubs');
        $this->assertSelectorExists('.tarmac-my-clubs-link.active[aria-current="page"]');
    }

    private function assertEntry(string $url): void
    {
        $this->assertResponseIsSuccessful($url);
        $this->assertSelectorCount(1, '.tarmac-my-clubs-link', $url);
        $this->assertSelectorExists('.dropdown-menu .tarmac-my-clubs-link[href="'.$this->www('/clubs').'"]', $url);
        $this->assertSelectorExists('.tarmac-my-clubs-link i.ti-home', $url);
        $this->assertSelectorTextContains('.tarmac-my-clubs-link', 'Mes clubs', $url);
    }

    private function memberOfClub(bool $admin = false): User
    {
        $member = $this->createUser('membre@example.test', admin: $admin);
        $club = $this->createClub('Beauce', 'beauce');
        $membership = new Membership();
        $club->addMembership($membership);
        $member->addMembership($membership);
        $this->entityManager()->flush();

        return $member;
    }

    private function club(string $path): string
    {
        return 'https://beauce.'.static::getContainer()->getParameter('domain').$path;
    }
}
