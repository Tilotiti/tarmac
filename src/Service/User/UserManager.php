<?php

namespace App\Service\User;

use App\Entity\Enum\IdentityProvider;
use App\Entity\Invitation;
use App\Entity\User;
use App\Security\Broker\Identity;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Les écritures d'un compte : lecture des nouveautés, lien avec Google ou Microsoft, premier mot de passe.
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

    public function link(User $user, IdentityProvider $provider, string $subject): void
    {
        $user->setSubject($provider, $subject);
        $this->entityManager->flush();
    }

    public function unlink(User $user, IdentityProvider $provider): void
    {
        $user->setSubject($provider, null);
        $this->entityManager->flush();
    }

    public function choosePassword(User $user, string $hashedPassword): void
    {
        $user->setPassword($hashedPassword);
        $this->entityManager->flush();
    }

    /**
     * Le compte d'une personne qui accepte son invitation avec Google ou Microsoft : il prend l'adresse invitée,
     * même quand l'identité porte une autre adresse, et naît sans mot de passe.
     */
    public function createFromInvitation(Invitation $invitation, Identity $identity): User
    {
        $user = new User();
        $user->setEmail((string) $invitation->getEmail());
        $user->setFirstname($invitation->getFirstname() ?? $identity->firstname);
        $user->setLastname($invitation->getLastname() ?? $identity->lastname);
        $user->setVerified(true);
        $user->setSubject($identity->provider, $identity->subject);

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        return $user;
    }
}
