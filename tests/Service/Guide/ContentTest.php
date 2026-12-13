<?php

namespace App\Tests\Service\Guide;

use App\Service\Guide\Folder;
use App\Service\Guide\Renderer;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Le vrai guide, docs/guide : chaque page se lit et se rend, et chaque lien d'une page vers une autre mène à une page.
 */
class ContentTest extends KernelTestCase
{
    public function testEveryPageRenders(): void
    {
        [$folder, $renderer] = $this->guide();

        $pages = $folder->tree()->all();
        self::assertGreaterThanOrEqual(17, \count($pages));
        foreach ($pages as $page) {
            $html = $renderer->render($page)->html;
            self::assertStringNotContainsString('[!', $html, $page->id.' : un encadré mal formé reste en texte.');
        }
    }

    public function testEveryOldAnchorHasItsPage(): void
    {
        [$folder] = $this->guide();

        foreach (\App\Controller\Public\GuideController::ANCHORS as $anchor => $id) {
            self::assertNotNull($folder->findById($id), sprintf('L\'ancre #%s mène à %s, qui n\'existe pas.', $anchor, $id));
        }
    }

    public function testEveryLinkBetweenPagesLeadsToAPage(): void
    {
        [$folder] = $this->guide();

        $broken = [];
        foreach ($folder->tree()->all() as $page) {
            $base = $page->category ? $page->urlPath : \dirname($page->urlPath);
            preg_match_all('/\]\((?!https?:|mailto:|#|\/|images\/)([^)\s#]+)(#[^)]*)?\)/', $folder->content($page), $links);
            foreach ($links[1] as $link) {
                $target = \App\Service\Guide\Markdown\ImageListener::normalize(('.' === $base ? '' : $base).'/'.$link);
                if (null === $folder->find($target) && '' !== $target) {
                    $broken[] = $page->id.' → '.$link;
                }
            }
        }
        self::assertSame([], $broken, 'Liens vers des pages absentes.');
    }

    /** @return array{Folder, Renderer} */
    private function guide(): array
    {
        self::bootKernel();
        $folder = new Folder(self::getContainer()->getParameter('kernel.project_dir').'/docs/guide', new ArrayAdapter(), true);
        $renderer = new Renderer($folder, self::getContainer()->get(UrlGeneratorInterface::class), self::getContainer()->get(TranslatorInterface::class), new ArrayAdapter(), true);

        return [$folder, $renderer];
    }
}
