<?php

namespace App\Tests\Service\User;

use App\Entity\User;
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
}
