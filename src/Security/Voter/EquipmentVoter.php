<?php

namespace App\Security\Voter;

use App\Entity\Equipment;
use App\Entity\User;
use App\Service\ClubResolver;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Ouvrir la fiche d'un équipement. Un membre du club ouvre un équipement du club ; un équipement privé
 * s'ouvre seulement à un Gestionnaire, à l'un de ses propriétaires ou à un administrateur.
 */
class EquipmentVoter extends Voter
{
    public const VIEW = 'EQUIPMENT_VIEW';

    public function __construct(
        private readonly ClubResolver $clubResolver,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::VIEW && $subject instanceof Equipment;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User) {
            return false;
        }

        /** @var Equipment $equipment */
        $equipment = $subject;

        // Hors de son sous-domaine, l'objet n'existe pas : 404, avant tout rôle, même pour un admin
        $this->clubResolver->assertCurrent($equipment->getClub());

        if ($user->isAdmin()) {
            return true;
        }

        $membership = $equipment->getClub()->getMembership($user);
        if (!$membership) {
            return false;
        }

        if (!$equipment->isPrivate() || $membership->isManager()) {
            return true;
        }

        return $equipment->getOwners()->contains($user);
    }
}
