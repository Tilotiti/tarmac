<?php

namespace App\Service\Guide\Markdown;

use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Node\Node;
use League\CommonMark\Node\NodeIterator;
use League\CommonMark\Node\StringContainerInterface;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * Donne à chaque titre un id stable tiré de son texte, et retient les h2 et h3 pour le sommaire.
 * Une instance par page rendue : elle accumule.
 */
final class HeadingRenderer implements NodeRendererInterface
{
    /** @var list<array{level: int, id: string, text: string}> */
    private array $toc = [];

    /** @var array<string, true> */
    private array $used = [];

    private readonly AsciiSlugger $slugger;

    public function __construct()
    {
        $this->slugger = new AsciiSlugger();
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): HtmlElement
    {
        if (!$node instanceof Heading) {
            throw new \InvalidArgumentException(sprintf('Nœud inattendu : %s.', $node::class));
        }

        $text = $this->plainText($node);
        $id = $this->uniqueId($this->slugger->slug($text)->lower()->toString());
        if (2 === $node->getLevel() || 3 === $node->getLevel()) {
            $this->toc[] = ['level' => $node->getLevel(), 'id' => $id, 'text' => $text];
        }

        return new HtmlElement('h'.$node->getLevel(), ['id' => $id], $childRenderer->renderNodes($node->children()));
    }

    /** @return list<array{level: int, id: string, text: string}> */
    public function getToc(): array
    {
        return $this->toc;
    }

    private function plainText(Heading $heading): string
    {
        $text = '';
        foreach (new NodeIterator($heading) as $child) {
            if ($child instanceof StringContainerInterface) {
                $text .= $child->getLiteral();
            }
        }

        return trim($text);
    }

    /** Le préfixe tient un titre à l'écart des id de la page autour ; la boucle sépare deux titres identiques. */
    private function uniqueId(string $slug): string
    {
        $base = 'h-'.('' === $slug ? 'section' : $slug);
        $id = $base;
        for ($n = 2; isset($this->used[$id]); ++$n) {
            $id = $base.'-'.$n;
        }
        $this->used[$id] = true;

        return $id;
    }
}
