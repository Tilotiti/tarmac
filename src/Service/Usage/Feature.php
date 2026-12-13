<?php

namespace App\Service\Usage;

/**
 * Une fonction de Tarmac dont l'usage se compte. Chaque cas désigne une ligne datée qu'un membre crée.
 */
enum Feature: string
{
    case Maintenance = 'maintenance';
    case Inspection = 'inspection';
    case TimeEntry = 'timeEntry';
    case Plan = 'plan';
    case Anomaly = 'anomaly';
    case Purchase = 'purchase';
    case Invitation = 'invitation';
    case JoinRequest = 'joinRequest';

    public function label(): string
    {
        return 'usageFeature' . ucfirst($this->value);
    }

    public function icon(): string
    {
        return match ($this) {
            self::Maintenance => 'ti-tool',
            self::Inspection => 'ti-shield-check',
            self::TimeEntry => 'ti-clock',
            self::Plan => 'ti-calendar-repeat',
            self::Anomaly => 'ti-alert-triangle',
            self::Purchase => 'ti-shopping-cart',
            self::Invitation => 'ti-mail',
            self::JoinRequest => 'ti-user-plus',
        };
    }
}
