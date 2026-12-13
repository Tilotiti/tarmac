<?php

namespace App\Tests\Security\Broker;

use App\Security\Broker\Identity;
use PHPUnit\Framework\TestCase;

class IdentityTest extends TestCase
{
    public function testGoogleTrustsEmailVerified(): void
    {
        self::assertTrue(Identity::fromGoogle(['sub' => 's', 'email' => 'A@Example.test', 'email_verified' => true])->emailVerified);
        self::assertFalse(Identity::fromGoogle(['sub' => 's', 'email' => 'a@example.test'])->emailVerified);
        self::assertSame('a@example.test', Identity::fromGoogle(['sub' => 's', 'email' => 'A@Example.test'])->email);
    }

    public function testMicrosoftWorkAccountNeedsXmsEdov(): void
    {
        self::assertFalse(Identity::fromMicrosoft(['sub' => 's', 'email' => 'a@corp.test', 'tid' => 'some-tenant'])->emailVerified);
        self::assertTrue(Identity::fromMicrosoft(['sub' => 's', 'email' => 'a@corp.test', 'tid' => 'some-tenant', 'xms_edov' => true])->emailVerified);
    }

    public function testMicrosoftPersonalAccountIsVerified(): void
    {
        self::assertTrue(Identity::fromMicrosoft(['sub' => 's', 'email' => 'a@outlook.test', 'tid' => Identity::MICROSOFT_CONSUMER_TENANT])->emailVerified);
    }

    public function testSubjectIsRequired(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        Identity::fromGoogle(['email' => 'a@example.test']);
    }
}
