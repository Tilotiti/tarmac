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

    /**
     * La couleur de la fonction dans les graphiques : une place fixe de la palette catégorielle, validée pour les
     * daltoniens. Elle suit la fonction, jamais son rang.
     */
    public function color(): string
    {
        return match ($this) {
            self::Maintenance => '#257de0',
            self::Inspection => '#f47230',
            self::TimeEntry => '#00b894',
            self::Plan => '#f2a600',
            self::Anomaly => '#ee7fac',
            self::Purchase => '#008a17',
            self::Invitation => '#6a4ce2',
            self::JoinRequest => '#ec4647',
        };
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
