<?php

namespace App\Security\Voter;

use App\Entity\Club;
use App\Entity\Equipment;
use App\Entity\Invitation;
use App\Entity\JoinRequest;
use App\Entity\Membership;
use App\Entity\Plan;
use App\Entity\PlanApplication;
use App\Entity\Specialisation;
use App\Entity\SubTask;
use App\Entity\Task;
use App\Entity\User;
use App\Service\ClubResolver;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class ClubVoter extends Voter
{
    public const VIEW = 'VIEW';
    public const MANAGE = 'MANAGE';
    public const INSPECT = 'INSPECT';
    public const PILOT = 'PILOT';

    public function __construct(
        private readonly ClubResolver $clubResolver
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        // Vote on these attributes regardless of subject (will resolve club internally)
        return in_array($attribute, [self::VIEW, self::MANAGE, self::INSPECT, self::PILOT]);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        // If user is not logged in, deny access
        if (!$user instanceof User) {
            return false;
        }

        $club = $this->clubOf($subject);

        // Admins have access to everything
        if ($user->isAdmin()) {
            return true;
        }

        if (!$club) {
            return false;
        }

        // Get user's membership for this club
        $membership = $club->getMembership($user);
        if (!$membership) {
            return false;
        }

        // Check specific permissions based on membership
        return match ($attribute) {
            self::VIEW => true, // User has membership, so they can view
            self::MANAGE => $membership->isManager(),
            self::INSPECT => $membership->isInspector(),
            self::PILOT => $membership->isPilote(),
            default => false,
        };
    }

    /**
     * Un club en sujet (écrans www, admin) vaut tel quel. Un objet d'un club donne son club, et n'existe
     * que sur le sous-domaine de ce club : ailleurs, 404, même pour un admin. Sans sujet, le sous-domaine
     * donne le club.
     */
    private function clubOf(mixed $subject): ?Club
    {
        $club = match (true) {
            $subject instanceof Club => $subject,
            $subject instanceof Plan,
            $subject instanceof Task,
            $subject instanceof Equipment,
            $subject instanceof Membership,
            $subject instanceof Invitation,
            $subject instanceof JoinRequest,
            $subject instanceof Specialisation => $subject->getClub(),
            $subject instanceof SubTask => $subject->getTask()->getClub(),
            $subject instanceof PlanApplication => $subject->getEquipment()->getClub(),
            default => null,
        };

        if ($club === null) {
            return $this->clubResolver->resolve();
        }

        if (!$subject instanceof Club) {
            $this->clubResolver->assertCurrent($club);
        }

        return $club;
    }
}

