<?php

namespace App\Tests\Service\Guide;

use App\Service\Guide\Screenshot\Manifest;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Personne ne prend une capture à la main : chaque image de docs/guide est la cible d'une capture de screenshots.yaml, et
 * chaque cible existe sur le disque. app:guide:screenshot les écrit (docs/guide/README.md, « Les captures »).
 *
 * Un rapport, pas une barrière : une PR laisse le guide de côté (phpunit.dist.xml exclut le groupe) ; /guide le lance.
 */
#[Group('guide-coverage')]
final class ScreenshotsTest extends TestCase
{
    private const GUIDE = __DIR__.'/../../../docs/guide';

    public function testEveryImageIsACaptureAndEveryCaptureIsOnDisk(): void
    {
        $targets = array_column(Manifest::load(self::GUIDE.'/screenshots.yaml')->shots(), 'file');
        sort($targets);

        $images = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::GUIDE, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && \in_array(strtolower($file->getExtension()), ['webp', 'png', 'jpg', 'jpeg', 'gif'], true)) {
                $images[] = substr($file->getPathname(), \strlen(self::GUIDE) + 1);
            }
        }
        sort($images);

        self::assertSame([], array_values(array_diff($images, $targets)), 'Images de docs/guide qu\'aucune capture de screenshots.yaml n\'écrit.');
        self::assertSame([], array_values(array_diff($targets, $images)), 'Captures de screenshots.yaml absentes du disque : lancez app:guide:screenshot.');
    }

    public function testEveryShotOpensTheCaptureServer(): void
    {
        foreach (Manifest::load(self::GUIDE.'/screenshots.yaml')->shots() as $shot) {
            self::assertMatchesRegularExpression('#^\{(www|club)\}/#', $shot['url'], $shot['file'].' : l\'adresse passe par {www} ou {club}.');
        }
    }
}
