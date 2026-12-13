<?php

namespace App\Tests\Security\Broker;

use App\Security\Broker\Origins;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OriginsTest extends TestCase
{
    #[DataProvider('allowed')]
    public function testAllowed(string $origin): void
    {
        self::assertTrue((new Origins('tarmac.center'))->isAllowed($origin));
    }

    #[DataProvider('refused')]
    public function testRefused(string $origin): void
    {
        self::assertFalse((new Origins('tarmac.center'))->isAllowed($origin));
    }

    public static function allowed(): iterable
    {
        yield ['https://www.tarmac.center'];
        yield ['https://www.tarmac.wip'];
        yield ['http://tarmac.localhost:8041'];
        yield ['https://localhost:8000'];
        yield ['http://localhost'];
        yield ['https://www.tarmac.localhost'];
    }

    public static function refused(): iterable
    {
        yield ['https://evil.example'];
        yield ['https://www.tarmac.center.evil.example'];
        yield ['http://www.tarmac.center'];
        yield ['https://localhost.evil.example'];
        yield ['https://evil.example/localhost'];
        yield ['https://www.tarmac.center/'];
        yield ['javascript://localhost'];
    }
}
