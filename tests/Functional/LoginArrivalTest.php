<?php

namespace App\Tests\Functional;

use App\Entity\Membership;
use App\Entity\User;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * La page d'arrivée après une connexion : un membre d'un seul club va dans son club.
 */
class LoginArrivalTest extends FunctionalTestCase
{
    private const PASSWORD = 'mot-de-passe-de-test';

    public function testMemberOfOneClubArrivesInTheClub(): void
    {
        $this->member();

        $this->logIn();

        self::assertResponseRedirects($this->clubUrl());
    }

    public function testAdminArrivesOnMyClubs(): void
    {
        $this->member(admin: true);

        $this->logIn();

        self::assertResponseRedirects($this->www('/clubs'));
    }

    public function testBookmarkedMyClubsStillJumpsAfterLogin(): void
    {
        $this->member();
        $this->client->request('GET', $this->www('/clubs'));

        $this->logIn();

        self::assertResponseRedirects($this->clubUrl());
    }

    public function testLoginPageWithASessionLeadsToTheClub(): void
    {
        $this->client->loginUser($this->member());

        $this->client->request('GET', $this->www('/login'));

        self::assertResponseRedirects($this->clubUrl());
    }

    private function logIn(): void
    {
        $crawler = $this->client->request('GET', $this->www('/login'));
        $this->client->submit($crawler->selectButton('Se connecter')->form(), [
            '_username' => 'membre@example.test',
            '_password' => self::PASSWORD,
        ]);
    }

    private function member(bool $admin = false): User
    {
        $member = $this->createUser('membre@example.test', admin: $admin);
        $member->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($member, self::PASSWORD));
        $club = $this->createClub('Beauce', 'beauce');
        $membership = new Membership();
        $club->addMembership($membership);
        $member->addMembership($membership);
        $this->entityManager()->flush();

        return $member;
    }

    private function clubUrl(): string
    {
        return 'https://beauce.'.static::getContainer()->getParameter('domain').'/';
    }
}
