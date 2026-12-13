<?php

namespace App\Security\Voter;

use App\Entity\Membership;
use App\Entity\User;
use App\Service\ClubResolver;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Ouvrir le carnet d'un membre. Le sujet est son adhésion au club. Le carnet s'ouvre seulement à ce membre,
 * à un Gestionnaire ou un Qualifié du club, ou à un administrateur.
 */
class LogbookVoter extends Voter
{
    public const VIEW = 'LOGBOOK_VIEW';

    public function __construct(
        private readonly ClubResolver $clubResolver,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::VIEW && $subject instanceof Membership;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User) {
            return false;
        }

        /** @var Membership $logbookOwner */
        $logbookOwner = $subject;
        $club = $logbookOwner->getClub();

        // Hors de son sous-domaine, l'objet n'existe pas : 404, avant tout rôle, même pour un admin
        $this->clubResolver->assertCurrent($club);

        if ($user->isAdmin() || $logbookOwner->getUser() === $user) {
            return true;
        }

        $membership = $club->getMembership($user);

        return $membership && ($membership->isManager() || $membership->isInspector());
    }
}
