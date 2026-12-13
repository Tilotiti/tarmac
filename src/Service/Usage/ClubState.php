<?php

namespace App\Service\Usage;

/**
 * L'état d'un club, tiré de ses actions et des visites de ses membres.
 */
enum ClubState: string
{
    case Active = 'active';
    case Declining = 'declining';
    case ReadOnly = 'readOnly';
    case Dormant = 'dormant';
    case NeverStarted = 'neverStarted';

    /**
     * Un club sans sous-tâche réalisée n'a jamais démarré, quoi qu'il fasse d'autre. Ensuite, les actions des 30
     * derniers jours décident ; sans action, les visites.
     */
    public static function of(bool $started, int $actions, int $previousActions, bool $visited): self
    {
        return match (true) {
            !$started => self::NeverStarted,
            $actions > 0 && 2 * $actions >= $previousActions => self::Active,
            $actions > 0 => self::Declining,
            $visited => self::ReadOnly,
            default => self::Dormant,
        };
    }

    public function label(): string
    {
        return 'usageState' . ucfirst($this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'green',
            self::Declining => 'orange',
            self::ReadOnly => 'blue',
            self::Dormant => 'secondary',
            self::NeverStarted => 'red',
        };
    }
}
