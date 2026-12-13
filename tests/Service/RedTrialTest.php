<?php

namespace App\Tests\Service;

use PHPUnit\Framework\TestCase;

class RedTrialTest extends TestCase
{
    public function testFailsOnPurpose(): void
    {
        self::assertSame(1, 2, 'Essai : la CI doit passer au rouge.');
    }
}
