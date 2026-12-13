<?php

namespace App\Tests\Service\News;

use App\Service\News\Folder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Filesystem\Filesystem;

class FolderTest extends TestCase
{
    private function folder(?string $directory = null): Folder
    {
        return new Folder($directory ?? \dirname(__DIR__, 2).'/fixtures/news', new ArrayAdapter(), false);
    }

    public function testListsPublicEntriesNewestFirst(): void
    {
        $entries = $this->folder()->all();

        self::assertSame(['2026-09-03-article', '2026-01-01-ligne'], array_map(fn ($entry) => $entry->name, $entries));

        $article = $entries[0];
        self::assertTrue($article->article);
        self::assertSame('Un article de test', $article->title);
        self::assertNull($article->text);
        self::assertSame('Le résumé de l\'article de test.', $article->summary);
        self::assertSame('entretien/taches', $article->guide);
        self::assertSame('2026-09-03', $article->date->format('Y-m-d'));
        self::assertStringContainsString('**corps**', $article->body);

        $line = $entries[1];
        self::assertFalse($line->article);
        self::assertSame('Une ligne de test.', $line->text);
        self::assertNull($line->title);
        self::assertNull($line->body);
    }

    public function testFindsOnlyPublicArticles(): void
    {
        $folder = $this->folder();

        self::assertSame('Un article de test', $folder->article('2026-09-03-article')?->title);
        self::assertNull($folder->article('2026-01-01-ligne'));
        self::assertNull($folder->article('2026-10-01-interne'));
        self::assertNull($folder->article('2026-01-01-inconnu'));
    }

    public function testLatestArticleDateIgnoresLines(): void
    {
        self::assertSame('2026-09-03', $this->folder()->latestArticleDate()?->format('Y-m-d'));
    }

    public function testSameDayEntriesKeepAStableOrder(): void
    {
        $directory = sys_get_temp_dir().'/news-'.bin2hex(random_bytes(4));
        $filesystem = new Filesystem();
        $filesystem->dumpFile($directory.'/2026-03-15-alpha.yaml', "scope: public\ntext: Alpha.\n");
        $filesystem->dumpFile($directory.'/2026-03-15-beta.yaml', "scope: public\ntext: Beta.\n");

        try {
            self::assertSame(
                ['2026-03-15-beta', '2026-03-15-alpha'],
                array_map(fn ($entry) => $entry->name, $this->folder($directory)->all()),
            );
        } finally {
            $filesystem->remove($directory);
        }
    }

    public function testRejectsBadName(): void
    {
        $directory = sys_get_temp_dir().'/news-'.bin2hex(random_bytes(4));
        $filesystem = new Filesystem();
        $filesystem->dumpFile($directory.'/pas-de-date.yaml', "scope: public\ntext: Sans date.\n");

        try {
            $this->expectException(\InvalidArgumentException::class);
            $this->folder($directory)->all();
        } finally {
            $filesystem->remove($directory);
        }
    }
}
