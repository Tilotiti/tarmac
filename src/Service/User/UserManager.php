<?php

namespace App\Service\User;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Les écritures d'un compte. Elle porte aujourd'hui la seule lecture des nouveautés.
 */
class UserManager
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function markNewsRead(User $user): void
    {
        $user->setNewsReadAt(new \DateTimeImmutable());
        $this->entityManager->flush();
    }
}
