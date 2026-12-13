<?php

namespace App\Tests\Functional;

use App\Entity\Enum\IdentityProvider;
use App\Entity\Invitation;
use App\Entity\Membership;
use App\Entity\User;
use App\Security\Broker\Identity;
use App\Security\Broker\PassCodec;
use App\Service\InvitationService;

class BrokerInvitationTest extends FunctionalTestCase
{
    public function testUnknownIdentityCreatesTheAccountUnderTheInvitedAddress(): void
    {
        $invitation = $this->invite('pilote@orange.example');

        $this->acceptWith($invitation, new Identity(IdentityProvider::Google, 'google-sub', 'pilote@gmail.example', true, 'Paul', 'Pilote'));

        self::assertResponseRedirects('https://beauce.tarmac.test/');
        $user = $this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'pilote@orange.example']);
        self::assertNotNull($user);
        self::assertSame('google-sub', $user->getSubject(IdentityProvider::Google));
        self::assertNull($user->getPassword());
        self::assertNull($this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'pilote@gmail.example']));
        self::assertCount(1, $this->entityManager()->getRepository(Membership::class)->findBy(['user' => $user]));
    }

    public function testLinkedIdentityJoinsWithItsOwnAccount(): void
    {
        $existing = $this->createUser('pilote@gmail.example');
        $existing->setSubject(IdentityProvider::Microsoft, 'ms-sub');
        $this->entityManager()->flush();
        $invitation = $this->invite('pilote@orange.example');

        $this->acceptWith($invitation, new Identity(IdentityProvider::Microsoft, 'ms-sub', 'pilote@gmail.example', true), 'Continuer avec Microsoft');

        self::assertResponseRedirects('https://beauce.tarmac.test/');
        $this->entityManager()->clear();
        $user = $this->entityManager()->getRepository(User::class)->find($existing->getId());
        self::assertSame('pilote@gmail.example', $user->getEmail());
        self::assertCount(1, $this->entityManager()->getRepository(Membership::class)->findBy(['user' => $user]));
        self::assertNull($this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'pilote@orange.example']));
    }

    public function testRefusedInvitationLeavesTheMemberOnTheClubList(): void
    {
        $existing = $this->createUser('pilote@gmail.example');
        $existing->setSubject(IdentityProvider::Google, 'google-sub');
        $this->entityManager()->flush();
        $invitation = $this->invite('pilote@orange.example');
        $crawler = $this->client->request('GET', $this->www('/invitation/'.$invitation->getToken()));
        // Pendant l'aller-retour, un autre compte prend l'invitation
        $invitation->setAcceptedBy($this->createUser('autre@example.test'));
        $this->entityManager()->flush();

        $this->client->submit($crawler->selectButton('Continuer avec Google')->form());
        $this->client->request('POST', $this->www('/connect/consume'), ['pass' => $this->issue(new Identity(IdentityProvider::Google, 'google-sub', 'pilote@gmail.example', true), $this->nonce())]);

        self::assertResponseRedirects($this->www('/clubs'));
        self::assertCount(0, $this->entityManager()->getRepository(Membership::class)->findBy(['user' => $existing]));
    }

    public function testPostWithoutCsrfTokenStartsNothing(): void
    {
        $invitation = $this->invite('pilote@orange.example');

        $this->client->request('POST', $this->www('/invitation/'.$invitation->getToken().'/connect/google'));

        self::assertResponseRedirects($this->www('/invitation/'.$invitation->getToken()));
    }

    public function testLoginPageInvitationNeverCreatesAnAccount(): void
    {
        $invitation = $this->invite('pilote@orange.example');

        $this->client->request('GET', $this->www('/connect/google?invitation='.$invitation->getToken()));
        $this->client->request('POST', $this->www('/connect/consume'), ['pass' => $this->issue(
            new Identity(IdentityProvider::Google, 'google-sub', 'pilote@gmail.example', true),
            $this->nonce(),
        )]);

        self::assertResponseRedirects($this->www('/login'));
        self::assertSame(0, $this->entityManager()->getRepository(User::class)->count([]));
    }

    private function invite(string $email): Invitation
    {
        $club = $this->createClub('Planeurs de Beauce', 'beauce');

        return static::getContainer()->get(InvitationService::class)->createInvitation($club, ['email' => $email]);
    }

    private function acceptWith(Invitation $invitation, Identity $identity, string $button = 'Continuer avec Google'): void
    {
        $this->client->request('GET', $this->www('/invitation/'.$invitation->getToken()));
        $this->client->submitForm($button);
        $this->client->request('POST', $this->www('/connect/consume'), ['pass' => $this->issue($identity, $this->nonce())]);
    }

    private function nonce(): string
    {
        parse_str((string) parse_url((string) $this->client->getResponse()->headers->get('Location'), \PHP_URL_QUERY), $parameters);

        return $parameters['nonce'];
    }

    private function issue(Identity $identity, string $nonce): string
    {
        return static::getContainer()->get(PassCodec::class)->issue($identity, 'https://www.tarmac.test', $nonce);
    }
}
