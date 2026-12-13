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

    public function testUnverifiedMicrosoftAddressIsRefused(): void
    {
        $this->createUser('pilote@corp.test');
        $identity = Identity::fromMicrosoft(['sub' => 'ms-sub', 'email' => 'pilote@corp.test', 'tid' => 'some-tenant']);

        $this->expectException(CustomUserMessageAuthenticationException::class);
        $this->resolver()->resolve($identity, null);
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

    private function resolver(): IdentityResolver
    {
        return static::getContainer()->get(IdentityResolver::class);
    }
}
