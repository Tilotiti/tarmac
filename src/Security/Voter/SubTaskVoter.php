<?php

namespace App\Security\Voter;

use App\Entity\Enum\EquipmentType;
use App\Entity\SubTask;
use App\Entity\User;
use App\Repository\MembershipRepository;
use App\Service\ClubResolver;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class SubTaskVoter extends Voter
{
    public const VIEW = 'SUBTASK_VIEW';
    public const EDIT = 'SUBTASK_EDIT';
    public const COMMENT = 'SUBTASK_COMMENT';
    public const CONTRIBUTE = 'SUBTASK_CONTRIBUTE';
    public const DO = 'SUBTASK_DO';
    public const INSPECT = 'SUBTASK_INSPECT';
    public const CANCEL = 'SUBTASK_CANCEL';
    public const REOPEN = 'SUBTASK_REOPEN';

    public function __construct(
        private readonly Security $security,
        private readonly MembershipRepository $membershipRepository,
        private readonly ClubResolver $clubResolver,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [
            self::VIEW,
            self::EDIT,
            self::COMMENT,
            self::CONTRIBUTE,
            self::DO ,
            self::INSPECT,
            self::CANCEL,
            self::REOPEN,
        ]) && $subject instanceof SubTask;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User) {
            return false;
        }

        // Hors de son sous-domaine, l'objet n'existe pas : 404, avant tout rôle, même pour un admin
        $this->clubResolver->assertCurrent($subject->getTask()->getClub());

        // Admins have access to most actions, but some actions keep business rules.
        if ($user->isAdmin() && $attribute !== self::INSPECT && $attribute !== self::EDIT && $attribute !== self::DO) {
            return true;
        }

        /** @var SubTask $subTask */
        $subTask = $subject;
        $task = $subTask->getTask();
        $club = $task->getClub();

        // Check if user has access to the club
        if (!$user->hasAccessToClub($club)) {
            return false;
        }

        $membership = $user->getMembershipForClub($club);
        $isManager = $user->isManagerOfClub($club);
        $isInspector = $user->isInspectorOfClub($club);
        $isPilote = $membership ? $membership->isPilote() : false;

        return match ($attribute) {
            self::VIEW => $this->canView($subTask, $user, $isManager, $isInspector, $isPilote),
            self::EDIT => $this->canEdit($subTask, $user, $isManager),
            self::COMMENT => true, // Any club member can comment
            self::CONTRIBUTE => $this->canContribute($subTask, $user, $isManager, $isInspector, $isPilote),
            self::DO => $this->canDo($subTask, $user, $isManager, $isInspector, $isPilote),
            self::INSPECT => $this->canInspect($subTask, $isInspector),
            self::CANCEL => $this->canCancel($subTask, $user, $isManager, $isInspector, $isPilote),
            self::REOPEN => $this->canReopen($subTask, $user, $isManager, $isInspector, $isPilote),
            default => false,
        };
    }

    private function canEdit(SubTask $subTask, User $user, bool $isManager): bool
    {
        // Can only edit open subtasks
        if ($subTask->getStatus() !== 'open') {
            return false;
        }

        // Managers can edit any open subtask
        if ($isManager) {
            return true;
        }

        // Members can edit their own open subtasks
        if ($subTask->getCreatedBy() && $subTask->getCreatedBy()->getId() === $user->getId()) {
            return true;
        }

        return false;
    }

    private function canCancel(SubTask $subTask, User $user, bool $isManager, bool $isInspector, bool $isPilote): bool
    {
        if ($subTask->getStatus() !== 'open') {
            return false;
        }
        return $this->canDo($subTask, $user, $isManager, $isInspector, $isPilote);
    }

    private function canView(SubTask $subTask, User $user, bool $isManager, bool $isInspector, bool $isPilote): bool
    {
        $task = $subTask->getTask();
        $equipment = $task->getEquipment();

        // Public equipment - any club member can view (including non-pilotes on aircraft)
        if (!$equipment->isPrivate()) {
            return true;
        }

        // Private equipment - only managers, inspectors, and owners
        if ($isManager || $isInspector) {
            return true;
        }

        // Check if user is an owner of the equipment
        return $equipment->getOwners()->contains($user);
    }

    private function canContribute(SubTask $subTask, User $user, bool $isManager, bool $isInspector, bool $isPilote): bool
    {
        // Can only contribute to open subtasks
        if ($subTask->getStatus() !== 'open') {
            return false;
        }

        // Must be able to view the subtask first
        if (!$this->canView($subTask, $user, $isManager, $isInspector, $isPilote)) {
            return false;
        }

        // Any club member who can view can contribute (including non-pilotes on aircraft)
        return true;
    }

    private function canDo(SubTask $subTask, User $user, bool $isManager, bool $isInspector, bool $isPilote): bool
    {
        // Cannot do if cancelled or closed or done
        if ($subTask->isCancelled() || $subTask->isClosed() || $subTask->isDone()) {
            return false;
        }

        $task = $subTask->getTask();
        $equipment = $task->getEquipment();

        // Check pilot rules for aircraft equipment
        if ($equipment->getType()->isAircraft()) {
            if ($isPilote) {
                return true;
            }

            // Non-pilots can only complete aircraft subtasks if at least one pilot exists in the club.
            // This lets managers/inspectors assign completion to an actual pilot when available.
            if (!$isManager && !$isInspector) {
                return false;
            }

            return $this->membershipRepository->count([
                'club' => $task->getClub(),
                'isPilote' => true,
            ]) > 0;
        }

        // Any club member can mark open subtasks as done (with pilot rules above)
        return true;
    }

    private function canInspect(SubTask $subTask, bool $isInspector): bool
    {
        // Must be an inspector
        if (!$isInspector) {
            return false;
        }

        // SubTask must require inspection
        if (!$subTask->requiresInspection()) {
            return false;
        }

        // SubTask must be done and not yet inspected
        return $subTask->isDone() && !$subTask->isInspected() && $subTask->getStatus() === 'done';
    }

    private function canReopen(SubTask $subTask, User $user, bool $isManager, bool $isInspector, bool $isPilote): bool
    {
        // SubTask must be closed
        if (!$subTask->isClosed()) {
            return false;
        }

        // Parent task must be open
        $task = $subTask->getTask();
        if (!$task->isOpen()) {
            return false;
        }

        $equipment = $task->getEquipment();

        // Check pilot rules for aircraft equipment (same as canDo)
        if ($equipment->getType()->isAircraft()) {
            // Non-pilotes cannot reopen aircraft subtasks (unless manager or inspector)
            if (!$isPilote && !$isManager && !$isInspector) {
                return false;
            }
        }

        // Any club member can reopen closed subtasks (with pilot rules above)
        return true;
    }
}


