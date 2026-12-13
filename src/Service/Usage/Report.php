<?php

namespace App\Service\Usage;

use App\Service\SubdomainService;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Les chiffres d'usage de Tarmac, pour l'administration. Chaque chiffre vient d'un comptage groupé en SQL :
 * aucune collection ne se charge.
 *
 * Une action est une ligne datée qu'un membre crée dans une fonction (voir Feature). Un club au sous-domaine
 * réservé (le club de démonstration) n'entre dans aucun chiffre. Un club désactivé figure dans la liste, pas dans
 * la vue d'ensemble ni dans les fonctions.
 */
class Report
{
    /**
     * Les actions de chaque fonction : club, auteur (null quand la ligne ne le garde pas), date.
     */
    private const ACTIONS = <<<'SQL'
        SELECT 'maintenance' AS feature, task.club_id, COALESCE(sub_task.completed_by_id, sub_task.done_by_id) AS user_id, sub_task.done_at AS at
            FROM sub_task JOIN task ON task.id = sub_task.task_id WHERE sub_task.done_at IS NOT NULL
        UNION ALL SELECT 'inspection', task.club_id, sub_task.inspected_by_id, sub_task.inspected_at
            FROM sub_task JOIN task ON task.id = sub_task.task_id WHERE sub_task.inspected_at IS NOT NULL
        UNION ALL SELECT 'timeEntry', membership.club_id, membership.user_id, contribution.created_at
            FROM contribution JOIN membership ON membership.id = contribution.membership_id
        UNION ALL SELECT 'plan', equipment.club_id, plan_application.applied_by_id, plan_application.applied_at
            FROM plan_application JOIN equipment ON equipment.id = plan_application.equipment_id
        UNION ALL SELECT 'anomaly', anomaly.club_id, anomaly.created_by_id, anomaly.created_at FROM anomaly
        UNION ALL SELECT 'purchase', purchase.club_id, purchase.created_by_id, purchase.created_at FROM purchase
        UNION ALL SELECT 'invitation', invitation.club_id, NULL, invitation.created_at FROM invitation
        UNION ALL SELECT 'joinRequest', join_request.club_id, join_request.handled_by_id, join_request.handled_at
            FROM join_request WHERE join_request.handled_at IS NOT NULL
        SQL;

    private readonly \DateTimeImmutable $now;

    /** @var array<int, array<string, array{actions: int, previous: int, recent: int, last: ?string}>>|null */
    private ?array $byClubAndFeature = null;

    /** @var list<array<string, mixed>>|null */
    private ?array $clubRows = null;

    public function __construct(private readonly Connection $connection, ?\DateTimeImmutable $now = null)
    {
        $this->now = $now ?? new \DateTimeImmutable();
    }

    /**
     * @return array{activeClubs7: int, activeClubs30: int, actingMembers: int, visitingMembers: int}
     */
    public function overview(): array
    {
        $enabled = array_column($this->clubRows(), 'active', 'id');
        $active7 = $active30 = 0;
        foreach ($this->byClubAndFeature() as $clubId => $features) {
            if (!($enabled[$clubId] ?? false)) {
                continue;
            }
            $active7 += array_sum(array_column($features, 'recent')) > 0 ? 1 : 0;
            $active30 += array_sum(array_column($features, 'actions')) > 0 ? 1 : 0;
        }

        $members = $this->connection->fetchAssociative(
            'SELECT
                (SELECT COUNT(DISTINCT action.user_id) FROM (' . self::ACTIONS . ') action JOIN club ON club.id = action.club_id
                    WHERE club.active AND club.subdomain NOT IN (:reserved) AND action.at >= :since AND action.at <= :now) AS acting,
                (SELECT COUNT(DISTINCT membership.user_id) FROM membership JOIN club ON club.id = membership.club_id
                    WHERE club.active AND club.subdomain NOT IN (:reserved) AND membership.last_visit_at >= :since) AS visiting',
            $this->window(['since' => $this->daysAgo(30)]),
            $this->types(),
        );

        return [
            'activeClubs7' => $active7,
            'activeClubs30' => $active30,
            'actingMembers' => (int) $members['acting'],
            'visitingMembers' => (int) $members['visiting'],
        ];
    }

    /**
     * Les actions de chaque semaine, du lundi au dimanche, la plus ancienne en tête ; la dernière est la semaine en cours.
     *
     * @return list<array{week: \DateTimeImmutable, actions: int}>
     */
    public function weeks(): array
    {
        $rows = $this->connection->fetchAllKeyValue(
            "SELECT TO_CHAR(DATE_TRUNC('week', action.at), 'YYYY-MM-DD') AS period, COUNT(*)
                FROM (" . self::ACTIONS . ') action JOIN club ON club.id = action.club_id
                WHERE club.active AND club.subdomain NOT IN (:reserved) AND action.at >= :since AND action.at <= :now
                GROUP BY period',
            $this->window(['since' => Period::Week->first($this->now)]),
            $this->types(),
        );

        return array_map(
            static fn (\DateTimeImmutable $week): array => ['week' => $week, 'actions' => (int) ($rows[$week->format('Y-m-d')] ?? 0)],
            $this->periods(Period::Week),
        );
    }

    /**
     * Les actions d'un club, par fonction et par période. Une fonction sans action sur la fenêtre ne figure pas.
     *
     * @return array{periods: list<\DateTimeImmutable>, rows: list<array{feature: Feature, counts: list<int>, total: int}>, totals: list<int>}
     */
    public function history(int $clubId, Period $period): array
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT action.feature, TO_CHAR(DATE_TRUNC(:unit, action.at), 'YYYY-MM-DD') AS period, COUNT(*) AS actions
                FROM (" . self::ACTIONS . ') action
                WHERE action.club_id = :club AND action.at >= :since AND action.at <= :now
                GROUP BY action.feature, period',
            ['unit' => $period->value, 'club' => $clubId, 'since' => $period->first($this->now), 'now' => $this->now],
            $this->types(),
        );
        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['feature']][$row['period']] = (int) $row['actions'];
        }

        $periods = $this->periods($period);
        $keys = array_map(static fn (\DateTimeImmutable $start): string => $start->format('Y-m-d'), $periods);
        $history = ['periods' => $periods, 'rows' => [], 'totals' => array_fill(0, count($periods), 0)];
        foreach (Feature::cases() as $feature) {
            if (!isset($counts[$feature->value])) {
                continue;
            }
            $line = array_map(static fn (string $key): int => $counts[$feature->value][$key] ?? 0, $keys);
            $history['rows'][] = ['feature' => $feature, 'counts' => $line, 'total' => array_sum($line)];
            foreach ($line as $index => $count) {
                $history['totals'][$index] += $count;
            }
        }

        return $history;
    }

    /**
     * @return list<\DateTimeImmutable>
     */
    private function periods(Period $period): array
    {
        $periods = [];
        for ($start = $period->first($this->now); $start <= $this->now; $start = $start->modify($period->step())) {
            $periods[] = $start;
        }

        return $periods;
    }

    /**
     * Une ligne par club, la dernière action la plus récente en tête ; un club sans action ferme la liste.
     *
     * @return list<ClubSummary>
     */
    public function clubs(): array
    {
        $byClub = $this->byClubAndFeature();
        $since = $this->daysAgo(30);
        $clubs = [];
        foreach ($this->clubRows() as $row) {
            $features = $byClub[$row['id']] ?? [];
            $used = array_keys(array_filter($features, static fn (array $counts): bool => $counts['actions'] > 0));
            $actions = array_sum(array_column($features, 'actions'));
            $last = array_filter(array_column($features, 'last'));
            $lastActionAt = [] === $last ? null : new \DateTimeImmutable(max($last));
            $lastVisitAt = null === $row['last_visit_at'] ? null : new \DateTimeImmutable($row['last_visit_at']);

            $clubs[] = new ClubSummary(
                id: (int) $row['id'],
                name: $row['name'],
                subdomain: $row['subdomain'],
                enabled: (bool) $row['active'],
                members: (int) $row['members'],
                equipments: (int) $row['equipments'],
                lastActionAt: $lastActionAt,
                lastVisitAt: $lastVisitAt,
                actions: $actions,
                doneSubTasks: $features[Feature::Maintenance->value]['actions'] ?? 0,
                features: array_values(array_map(
                    static fn (Feature $feature): array => ['feature' => $feature, 'actions' => $features[$feature->value]['actions']],
                    array_filter(Feature::cases(), static fn (Feature $feature): bool => in_array($feature->value, $used, true)),
                )),
                state: ClubState::of(
                    started: null !== ($features[Feature::Maintenance->value]['last'] ?? null),
                    actions: $actions,
                    previousActions: array_sum(array_column($features, 'previous')),
                    visited: null !== $lastVisitAt && $lastVisitAt >= $since,
                ),
            );
        }

        usort($clubs, static fn (ClubSummary $a, ClubSummary $b): int => [null === $a->lastActionAt, $b->lastActionAt, $a->name] <=> [null === $b->lastActionAt, $a->lastActionAt, $b->name]);

        return $clubs;
    }

    /**
     * Pour chaque fonction, sur 30 jours : les clubs actifs qui s'en servent et le nombre d'actions, la plus utilisée en tête.
     *
     * @return list<array{feature: Feature, clubs: int, actions: int}>
     */
    public function features(): array
    {
        $enabled = array_column($this->clubRows(), 'active', 'id');
        $features = [];
        foreach (Feature::cases() as $feature) {
            $features[$feature->value] = ['feature' => $feature, 'clubs' => 0, 'actions' => 0];
        }
        foreach ($this->byClubAndFeature() as $clubId => $counts) {
            if (!($enabled[$clubId] ?? false)) {
                continue;
            }
            foreach ($counts as $feature => $count) {
                if ($count['actions'] > 0) {
                    ++$features[$feature]['clubs'];
                    $features[$feature]['actions'] += $count['actions'];
                }
            }
        }

        $features = array_values($features);
        usort($features, static fn (array $a, array $b): int => [$b['clubs'], $b['actions']] <=> [$a['clubs'], $a['actions']]);

        return $features;
    }

    /**
     * Par club et par fonction : actions des 30 derniers jours, des 30 jours d'avant, des 7 derniers jours, et la
     * date de la dernière action. Une date future (saisie erronée) ne compte pas.
     *
     * @return array<int, array<string, array{actions: int, previous: int, recent: int, last: ?string}>>
     */
    private function byClubAndFeature(): array
    {
        if (null !== $this->byClubAndFeature) {
            return $this->byClubAndFeature;
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT action.club_id, action.feature,
                    COUNT(*) FILTER (WHERE action.at >= :since30) AS actions,
                    COUNT(*) FILTER (WHERE action.at >= :since60 AND action.at < :since30) AS previous,
                    COUNT(*) FILTER (WHERE action.at >= :since7) AS recent,
                    MAX(action.at) AS last
                FROM (' . self::ACTIONS . ') action JOIN club ON club.id = action.club_id
                WHERE club.subdomain NOT IN (:reserved) AND action.at <= :now
                GROUP BY action.club_id, action.feature',
            $this->window(['since7' => $this->daysAgo(7), 'since30' => $this->daysAgo(30), 'since60' => $this->daysAgo(60)]),
            $this->types(),
        );

        $this->byClubAndFeature = [];
        foreach ($rows as $row) {
            $this->byClubAndFeature[(int) $row['club_id']][$row['feature']] = [
                'actions' => (int) $row['actions'],
                'previous' => (int) $row['previous'],
                'recent' => (int) $row['recent'],
                'last' => $row['last'],
            ];
        }

        return $this->byClubAndFeature;
    }

    /**
     * @return list<array{id: int, name: string, subdomain: string, active: bool, members: int, equipments: int, last_visit_at: ?string}>
     */
    private function clubRows(): array
    {
        return $this->clubRows ??= $this->connection->fetchAllAssociative(
            'SELECT club.id, club.name, club.subdomain, club.active,
                    COALESCE(membership_count.members, 0) AS members,
                    COALESCE(equipment_count.equipments, 0) AS equipments,
                    membership_count.last_visit_at
                FROM club
                LEFT JOIN (SELECT club_id, COUNT(*) AS members, MAX(last_visit_at) AS last_visit_at FROM membership GROUP BY club_id) membership_count
                    ON membership_count.club_id = club.id
                LEFT JOIN (SELECT club_id, COUNT(*) AS equipments FROM equipment GROUP BY club_id) equipment_count
                    ON equipment_count.club_id = club.id
                WHERE club.subdomain NOT IN (:reserved)',
            ['reserved' => SubdomainService::RESERVED],
            ['reserved' => ArrayParameterType::STRING],
        );
    }

    private function daysAgo(int $days): \DateTimeImmutable
    {
        return $this->now->modify(sprintf('-%d days', $days));
    }

    /**
     * @param array<string, \DateTimeImmutable> $dates
     *
     * @return array<string, mixed>
     */
    private function window(array $dates): array
    {
        return ['reserved' => SubdomainService::RESERVED, 'now' => $this->now] + $dates;
    }

    /**
     * @return array<string, mixed>
     */
    private function types(): array
    {
        return [
            'reserved' => ArrayParameterType::STRING,
            'now' => 'datetimetz_immutable',
            'since' => 'datetimetz_immutable',
            'since7' => 'datetimetz_immutable',
            'since30' => 'datetimetz_immutable',
            'since60' => 'datetimetz_immutable',
        ];
    }
}
