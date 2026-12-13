<?php

namespace App\Tests\Service\Guide;

use App\Service\Guide\Screenshot\Manifest;
use App\Service\Guide\Screenshot\VerifiedStamp;
use PHPUnit\Framework\TestCase;

class ManifestTest extends TestCase
{
    public function testTheRepositoryManifestLoads(): void
    {
        $manifest = Manifest::load(__DIR__.'/../../../docs/guide/screenshots.yaml');

        self::assertSame(1440, $manifest->width);
        self::assertNotSame([], $manifest->shots());
    }

    public function testAFileOutsideImagesIsRefused(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'manifest');
        file_put_contents($file, "shots:\n  - file: entretien/taches.webp\n    url: '{club}/tasks'\n");

        try {
            $this->expectException(\RuntimeException::class);
            Manifest::load($file);
        } finally {
            unlink($file);
        }
    }

    public function testVerifiedIsAddedThenReplaced(): void
    {
        $page = "---\ntitle: Tâches\n---\nTexte\n";

        $once = VerifiedStamp::withVerified($page, '2026-12-13');
        self::assertSame("---\ntitle: Tâches\nverified: 2026-12-13\n---\nTexte\n", $once);
        self::assertSame("---\ntitle: Tâches\nverified: 2027-01-02\n---\nTexte\n", VerifiedStamp::withVerified($once, '2027-01-02'));
    }
}
