<?php

namespace App\Service\Usage;

/**
 * Le pas d'un historique d'actions : douze semaines ou douze mois, la période en cours en dernier.
 */
enum Period: string
{
    case Week = 'week';
    case Month = 'month';

    public const COUNT = 12;

    /** Le début de la plus ancienne période affichée. */
    public function first(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return match ($this) {
            self::Week => $now->modify('monday this week')->setTime(0, 0)->modify(sprintf('-%d weeks', self::COUNT - 1)),
            self::Month => $now->modify('first day of this month')->setTime(0, 0)->modify(sprintf('-%d months', self::COUNT - 1)),
        };
    }

    public function step(): string
    {
        return '+1 ' . $this->value;
    }

    public function format(): string
    {
        return match ($this) {
            self::Week => 'd/m',
            self::Month => 'm/y',
        };
    }

    public function label(): string
    {
        return 'usagePeriod' . ucfirst($this->value);
    }
}
