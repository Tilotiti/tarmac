<?php

namespace App\Tests\Service\Guide;

use App\Service\Guide\Folder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Filesystem\Filesystem;

class FolderTest extends TestCase
{
    private ?string $directory = null;

    protected function tearDown(): void
    {
        if (null !== $this->directory) {
            (new Filesystem())->remove($this->directory);
        }
    }

    public function testTreeFollowsOrderAndSlugs(): void
    {
        $folder = $this->folder(__DIR__.'/../../fixtures/guide');

        $tree = $folder->tree();
        self::assertSame('Guide de test', $tree->title);
        self::assertSame(['entretien'], array_map(static fn ($page) => $page->id, $tree->children));
        self::assertSame(['entretien/taches', 'entretien/plans'], array_map(static fn ($page) => $page->id, $tree->children[0]->children));
        self::assertSame('entretien/les-taches', $folder->findById('entretien/taches')?->urlPath);
        self::assertSame(['club_tasks'], $folder->find('entretien/les-taches')?->routes);
        self::assertNull($folder->find('entretien/taches'));
    }

    public function testImageStaysInsideImagesFolders(): void
    {
        $folder = $this->folder(__DIR__.'/../../fixtures/guide');

        self::assertNotNull($folder->image('entretien/images/taches-1.webp'));
        self::assertNull($folder->image('entretien/taches.md'));
        self::assertNull($folder->image('entretien/images/../taches.md'));
        self::assertNull($folder->image('entretien/images/absente.webp'));
    }

    public function testAPageWithoutTitleIsRefused(): void
    {
        $this->write(['index.md' => "---\ntitle: Accueil\n---\n", 'page.md' => "---\norder: 1\n---\nTexte\n"]);

        $this->expectExceptionMessage('« title » manque');
        $this->folder($this->directory)->tree();
    }

    public function testTwoPagesAtTheSameAddressAreRefused(): void
    {
        $this->write(['index.md' => "---\ntitle: Accueil\n---\n", 'a.md' => "---\ntitle: A\nslug: meme\n---\n", 'b.md' => "---\ntitle: B\nslug: meme\n---\n"]);

        $this->expectExceptionMessage('Deux pages du guide répondent à /guide/meme');
        $this->folder($this->directory)->tree();
    }

    private function folder(string $directory): Folder
    {
        return new Folder($directory, new ArrayAdapter(), true);
    }

    /** @param array<string, string> $files */
    private function write(array $files): void
    {
        $this->directory = sys_get_temp_dir().'/guide-'.bin2hex(random_bytes(4));
        foreach ($files as $name => $content) {
            (new Filesystem())->dumpFile($this->directory.'/'.$name, $content);
        }
    }
}
