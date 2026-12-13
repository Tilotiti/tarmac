<?php

namespace App\Service\Usage;

/**
 * Les chiffres d'usage d'un club, sur les 30 derniers jours sauf mention contraire.
 */
final readonly class ClubSummary
{
    /**
     * @param list<array{feature: Feature, actions: int}> $features les fonctions utilisées sur 30 jours, avec leurs actions
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $subdomain,
        public bool $enabled,
        public int $members,
        public int $equipments,
        public ?\DateTimeImmutable $lastActionAt,
        public ?\DateTimeImmutable $lastVisitAt,
        public int $actions,
        public int $doneSubTasks,
        public array $features,
        public ClubState $state,
    ) {
    }
}
