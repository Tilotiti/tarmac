<?php

namespace App\Security;

use App\Entity\Invitation;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Security\Broker\Identity;
use App\Service\User\UserManager;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

/**
 * Le compte Tarmac d'une identité Google ou Microsoft. Dans l'ordre : le compte relié à cette identité ; le compte
 * de l'adresse, quand le fournisseur la garantit (le lien s'écrit alors) ; un compte neuf, seulement depuis le
 * formulaire d'une invitation ; sinon un refus. Une adresse inconnue n'ouvre jamais de compte.
 */
final readonly class IdentityResolver
{
    public function __construct(
        private UserRepository $users,
        private UserManager $userManager,
    ) {
    }

    /** @throws CustomUserMessageAuthenticationException */
    public function resolve(Identity $identity, ?Invitation $creating): User
    {
        $linked = $this->users->findOneBy([$identity->provider->value.'Subject' => $identity->subject]);
        if ($linked instanceof User) {
            return $linked;
        }

        if ($identity->emailVerified && null !== $identity->email) {
            $user = $this->users->findOneBy(['email' => mb_strtolower($identity->email)]);
            if ($user instanceof User) {
                // Un compte désactivé ne change pas : UserChecker refuse ensuite la connexion.
                // Un compte déjà relié à une autre identité du même fournisseur garde son lien.
                if ($user->isActive() && null === $user->getSubject($identity->provider)) {
                    $this->userManager->linkByAddress($user, $identity->provider, $identity->subject);
                }

                return $user;
            }
        }

        if (null !== $creating && !$creating->isLocked() && null === $this->users->findOneBy(['email' => $creating->getEmail()])) {
            return $this->userManager->createFromInvitation($creating, $identity);
        }

        throw new CustomUserMessageAuthenticationException('socialAccountUnknown');
    }
}
