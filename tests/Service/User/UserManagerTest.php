<?php

namespace App\Tests\Service\User;

use App\Entity\Enum\IdentityProvider;
use App\Entity\User;
use App\Security\Broker\Identity;
use App\Service\InvitationService;
use App\Service\User\UserManager;
use App\Tests\Functional\FunctionalTestCase;

class UserManagerTest extends FunctionalTestCase
{
    public function testMarkNewsReadStoresNow(): void
    {
        $user = $this->createUser('lecteur@example.com');
        $user->setNewsReadAt(new \DateTimeImmutable('2020-01-01'));
        $this->entityManager()->flush();

        (new UserManager($this->entityManager()))->markNewsRead($user);
        $this->entityManager()->clear();

        $stored = $this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'lecteur@example.com']);
        self::assertEqualsWithDelta(time(), $stored->getNewsReadAt()->getTimestamp(), 5);
    }

    public function testNewAccountHasReadEverything(): void
    {
        self::assertEqualsWithDelta(time(), (new User())->getNewsReadAt()->getTimestamp(), 5);
    }

    public function testLinkWritesTheSubject(): void
    {
        $user = $this->createUser('pilote@example.test');

        $this->manager()->link($user, IdentityProvider::Google, 'google-sub-1');
        $this->entityManager()->clear();

        $stored = $this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'pilote@example.test']);
        self::assertSame('google-sub-1', $stored->getSubject(IdentityProvider::Google));
        self::assertNull($stored->getSubject(IdentityProvider::Microsoft));
    }

    public function testUnlinkClearsTheSubject(): void
    {
        $user = $this->createUser('pilote@example.test');
        $this->manager()->link($user, IdentityProvider::Microsoft, 'ms-sub-1');

        $this->manager()->unlink($user, IdentityProvider::Microsoft);
        $this->entityManager()->clear();

        $stored = $this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'pilote@example.test']);
        self::assertNull($stored->getSubject(IdentityProvider::Microsoft));
    }

    public function testChoosePasswordStoresTheHash(): void
    {
        $user = $this->createUser('pilote@example.test');
        $user->setPassword(null);

        $this->manager()->choosePassword($user, 'hash');

        self::assertSame('hash', $user->getPassword());
        self::assertTrue($user->hasPassword());
    }

    public function testCreateFromInvitationUsesTheInvitedAddress(): void
    {
        $club = $this->createClub('Planeurs de Beauce', 'beauce');
        $invitation = static::getContainer()->get(InvitationService::class)
            ->createInvitation($club, ['email' => 'pilote@orange.example']);
        $identity = new Identity(IdentityProvider::Google, 'google-sub-2', 'pilote@gmail.example', true, 'Paul', 'Pilote');

        $user = $this->manager()->createFromInvitation($invitation, $identity);
        $this->entityManager()->clear();

        $stored = $this->entityManager()->getRepository(User::class)->find($user->getId());
        self::assertSame('pilote@orange.example', $stored->getEmail());
        self::assertSame('google-sub-2', $stored->getSubject(IdentityProvider::Google));
        self::assertNull($stored->getPassword());
        self::assertTrue($stored->isVerified());
        self::assertSame('Paul', $stored->getFirstname());
    }

    private function manager(): UserManager
    {
        return static::getContainer()->get(UserManager::class);
    }
}
