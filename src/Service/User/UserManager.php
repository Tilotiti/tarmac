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

    /**
     * Le lien écrit parce que Google ou Microsoft garantit l'adresse du compte. Un compte jamais vérifié a pu naître
     * sous l'adresse d'un autre, avec un mot de passe que le vrai titulaire ignore : la preuve du fournisseur vérifie
     * l'adresse et efface ce mot de passe. Les sessions et les cookies « se souvenir de moi » tombent avec lui.
     */
    public function linkByAddress(User $user, IdentityProvider $provider, string $subject): void
    {
        if (!$user->isVerified()) {
            $user->setVerified(true);
            $user->setPassword(null);
        }
        $this->link($user, $provider, $subject);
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
