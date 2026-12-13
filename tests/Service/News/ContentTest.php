<?php

namespace App\Tests\Service\News;

use App\Service\News\Folder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * Le contenu réel de docs/news : chaque entrée se lit (docs/news/README.md).
 */
class ContentTest extends TestCase
{
    private const DIRECTORY = __DIR__.'/../../../docs/news';

    public function testEveryEntryReads(): void
    {
        $entries = (new Folder(self::DIRECTORY, new ArrayAdapter(), true))->entries();

        self::assertGreaterThanOrEqual(9, \count(array_filter($entries, fn ($entry) => $entry->article)));
    }

    public function testHeadwayIsGone(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::DIRECTORY, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            self::assertStringNotContainsStringIgnoringCase('headway', file_get_contents($file->getPathname()), $file->getPathname());
        }
    }
}
