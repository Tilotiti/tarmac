<?php

namespace App\Tests\Security;

use App\Entity\Enum\IdentityProvider;
use App\Entity\User;
use App\Security\Broker\Identity;
use App\Security\IdentityResolver;
use App\Tests\Functional\FunctionalTestCase;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

class IdentityResolverTest extends FunctionalTestCase
{
    public function testLinkedIdentityFindsItsAccount(): void
    {
        $user = $this->createUser('pilote@example.test');
        $user->setSubject(IdentityProvider::Google, 'google-sub');
        $this->entityManager()->flush();

        $found = $this->resolver()->resolve(new Identity(IdentityProvider::Google, 'google-sub', 'autre@example.test', false), null);

        self::assertSame($user->getId(), $found->getId());
    }

    public function testVerifiedAddressLinksTheAccount(): void
    {
        $user = $this->createUser('pilote@example.test');

        $found = $this->resolver()->resolve(new Identity(IdentityProvider::Google, 'google-sub', 'Pilote@example.test', true), null);
        $this->entityManager()->clear();

        self::assertSame($user->getId(), $found->getId());
        $stored = $this->entityManager()->getRepository(User::class)->find($user->getId());
        self::assertSame('google-sub', $stored->getSubject(IdentityProvider::Google));
    }

    public function testUnverifiedAccountLosesThePasswordItWasCreatedWith(): void
    {
        // Quelqu'un a ouvert un compte sous l'adresse d'un autre, sans la vérifier, avec un mot de passe à lui
        $user = $this->createUser('victime@example.test', verified: false);
        $user->setPassword('hash-de-l-intrus');
        $this->entityManager()->flush();

        $this->resolver()->resolve(new Identity(IdentityProvider::Google, 'google-sub', 'victime@example.test', true), null);
        $stored = $this->reload($user);

        self::assertTrue($stored->isVerified());
        self::assertNull($stored->getPassword());
        self::assertSame('google-sub', $stored->getSubject(IdentityProvider::Google));
    }

    public function testDisabledAccountIsNotLinked(): void
    {
        $user = $this->createUser('pilote@example.test');
        $user->setActive(false);
        $this->entityManager()->flush();

        $this->resolver()->resolve(new Identity(IdentityProvider::Google, 'google-sub', 'pilote@example.test', true), null);

        self::assertNull($this->reload($user)->getSubject(IdentityProvider::Google));
    }

    public function testUnverifiedMicrosoftAddressIsRefused(): void
    {
        $this->createUser('pilote@corp.test');
        $identity = Identity::fromMicrosoft(['sub' => 'ms-sub', 'email' => 'pilote@corp.test', 'tid' => 'some-tenant']);

        try {
            $this->resolver()->resolve($identity, null);
            self::fail('A work address without xms_edov must not match.');
        } catch (CustomUserMessageAuthenticationException $exception) {
            self::assertSame('socialAccountUnknown', $exception->getMessageKey());
        }
    }

    public function testUnknownAddressIsRefused(): void
    {
        try {
            $this->resolver()->resolve(new Identity(IdentityProvider::Google, 'google-sub', 'inconnu@example.test', true), null);
            self::fail('An unknown address must not open an account.');
        } catch (CustomUserMessageAuthenticationException $exception) {
            self::assertSame('socialAccountUnknown', $exception->getMessageKey());
        }
        self::assertNull($this->entityManager()->getRepository(User::class)->findOneBy(['email' => 'inconnu@example.test']));
    }

    private function reload(User $user): User
    {
        $this->entityManager()->clear();

        return $this->entityManager()->getRepository(User::class)->find($user->getId());
    }

    private function resolver(): IdentityResolver
    {
        return static::getContainer()->get(IdentityResolver::class);
    }
}
