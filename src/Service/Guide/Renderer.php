<?php

namespace App\Service\Guide;

use App\Service\Guide\Markdown\CalloutRenderer;
use App\Service\Guide\Markdown\HeadingRenderer;
use App\Service\Guide\Markdown\ImageListener;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Rend une page du guide en HTML. Le HTML brut passe : le texte vient du dépôt et passe en relecture, jamais d'un
 * visiteur. Le résultat va dans cache.system ; en debug, une page se rend à chaque requête.
 */
class Renderer
{
    public function __construct(
        private readonly Folder $folder,
        private readonly UrlGeneratorInterface $urls,
        private readonly TranslatorInterface $translator,
        private readonly CacheInterface $cache,
        private readonly bool $debug,
    ) {
    }

    public function render(Page $page): RenderedPage
    {
        if ($this->debug) {
            return $this->doRender($page);
        }

        return $this->cache->get('guide_html_'.hash('xxh128', $this->folder->directory().'|'.$page->id), fn (): RenderedPage => $this->doRender($page));
    }

    private function doRender(Page $page): RenderedPage
    {
        $headings = new HeadingRenderer();

        $environment = new Environment(['html_input' => 'allow', 'allow_unsafe_links' => false]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new AutolinkExtension());
        $environment->addExtension(new StrikethroughExtension());
        $environment->addExtension(new TableExtension());
        $environment->addRenderer(Heading::class, $headings, 10);
        $environment->addRenderer(BlockQuote::class, new CalloutRenderer($this->translator), 10);
        $environment->addEventListener(DocumentParsedEvent::class, new ImageListener($this->urls, $page, $this->folder->directory()));

        $html = (string) (new MarkdownConverter($environment))->convert($this->folder->content($page));

        return new RenderedPage($html, $headings->getToc());
    }
}
