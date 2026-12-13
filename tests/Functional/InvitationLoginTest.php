<?php

namespace App\Tests\Functional;

use App\Entity\Membership;
use App\Entity\User;
use App\Service\InvitationService;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class InvitationLoginTest extends FunctionalTestCase
{
    public function testExistingUserLoggingInFromInvitationJoinsTheClub(): void
    {
        [$user, $token] = $this->inviteExistingUser();

        $this->client->request('GET', $this->www('/invitation/' . $token));
        $this->assertResponseRedirects($this->www('/login?invitation=' . $token));

        $crawler = $this->client->followRedirect();
        $this->assertSame('pilote@example.test', $crawler->filter('input[name="_username"]')->attr('value'));

        $this->client->submitForm('Se connecter', ['_password' => 'motdepasse']);

        $this->assertResponseRedirects($this->www('/invitation/' . $token));
        $this->assertMembershipCreated($user);
    }

    public function testEmailCaseIsIgnored(): void
    {
        [$user, $token] = $this->inviteExistingUser('Pilote@Example.TEST');

        $this->client->request('GET', $this->www('/invitation/' . $token));
        $this->assertResponseRedirects($this->www('/login?invitation=' . $token));

        $this->client->followRedirect();
        $this->client->submitForm('Se connecter', ['_username' => 'PILOTE@example.test', '_password' => 'motdepasse']);

        $this->assertResponseRedirects($this->www('/invitation/' . $token));
        $this->assertMembershipCreated($user);
    }

    public function testAccountCreatedAfterTheInvitationGoesToLogin(): void
    {
        $club = $this->createClub('Planeurs de Beauce', 'beauce');
        $invitation = static::getContainer()->get(InvitationService::class)
            ->createInvitation($club, ['email' => 'pilote@example.test']);
        $this->createUser('pilote@example.test');

        $this->client->request('GET', $this->www('/invitation/' . $invitation->getToken()));

        $this->assertResponseRedirects($this->www('/login?invitation=' . $invitation->getToken()));
    }

    public function testNewEmailStillGetsTheRegistrationForm(): void
    {
        $club = $this->createClub('Planeurs de Beauce', 'beauce');
        $invitation = static::getContainer()->get(InvitationService::class)
            ->createInvitation($club, ['email' => 'nouveau@example.test']);

        $this->client->request('GET', $this->www('/invitation/' . $invitation->getToken()));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('form[name="registration_form"] button[type="submit"]', 'Créer mon compte et rejoindre');
    }

    public function testRegistrationFromAnInvitationLogsTheMemberIn(): void
    {
        $club = $this->createClub('Planeurs de Beauce', 'beauce');
        $invitation = static::getContainer()->get(InvitationService::class)
            ->createInvitation($club, ['email' => 'nouveau@example.test', 'firstname' => 'Paul', 'lastname' => 'Pilote']);

        $this->client->request('GET', $this->www('/invitation/' . $invitation->getToken()));
        $this->client->submitForm('Créer mon compte et rejoindre', [
            'registration_form[plainPassword][first]' => 'Planeur-Beauce-2026',
            'registration_form[plainPassword][second]' => 'Planeur-Beauce-2026',
        ]);

        $this->assertResponseRedirects('https://beauce.tarmac.test/');
        $this->client->request('GET', $this->www('/profile'));
        $this->assertResponseIsSuccessful();
    }

    public function testInvitationSurvivesAWrongPassword(): void
    {
        [$user, $token] = $this->inviteExistingUser();

        $this->client->request('GET', $this->www('/login?invitation=' . $token));
        $this->client->submitForm('Se connecter', ['_username' => 'pilote@example.test', '_password' => 'mauvais']);
        $this->client->followRedirect();
        $this->client->submitForm('Se connecter', ['_username' => 'pilote@example.test', '_password' => 'motdepasse']);

        $this->assertResponseRedirects($this->www('/invitation/' . $token));
        $this->assertMembershipCreated($user);
    }

    /**
     * @return array{User, string}
     */
    private function inviteExistingUser(string $invitedEmail = 'pilote@example.test'): array
    {
        $user = $this->createUser('pilote@example.test');
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $user->setPassword($hasher->hashPassword($user, 'motdepasse'));
        $this->entityManager()->flush();

        $club = $this->createClub('Planeurs de Beauce', 'beauce');
        $invitation = static::getContainer()->get(InvitationService::class)
            ->createInvitation($club, ['email' => $invitedEmail]);

        return [$user, $invitation->getToken()];
    }

    private function assertMembershipCreated(User $user): void
    {
        $this->client->followRedirect();

        $membership = $this->entityManager()->getRepository(Membership::class)->findOneBy(['user' => $user]);
        $this->assertNotNull($membership);
        $this->assertSame('beauce', $membership->getClub()->getSubdomain());
    }
}
