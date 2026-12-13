<?php

namespace App\Tests\Service\Usage;

use App\Service\Usage\Period;
use PHPUnit\Framework\TestCase;

class PeriodTest extends TestCase
{
    public function testWeekWindowStartsOnAMonday(): void
    {
        $now = new \DateTimeImmutable('2026-12-13 15:00');

        self::assertEquals(new \DateTimeImmutable('2026-09-21 00:00'), Period::Week->first($now));
        self::assertSame('+1 week', Period::Week->step());
    }

    public function testMonthWindowStartsOnTheFirstDay(): void
    {
        $now = new \DateTimeImmutable('2026-12-13 15:00');

        self::assertEquals(new \DateTimeImmutable('2026-01-01 00:00'), Period::Month->first($now));
        self::assertSame('+1 month', Period::Month->step());
    }
}
