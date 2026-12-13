<?php

namespace App\Service\Guide\Markdown;

use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Les encadrés : une citation dont la première ligne est [!NOTE], [!TIP], [!WARNING] ou [!IMPORTANT] devient une alerte
 * Tabler, titrée par sa sorte (guideCallout*). Toute autre citation reste une citation.
 */
final class CalloutRenderer implements NodeRendererInterface
{
    private const TONES = ['NOTE' => 'info', 'TIP' => 'success', 'WARNING' => 'warning', 'IMPORTANT' => 'danger'];

    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): HtmlElement
    {
        if (!$node instanceof BlockQuote) {
            throw new \InvalidArgumentException(sprintf('Nœud inattendu : %s.', $node::class));
        }

        $kind = $this->detachMarker($node);
        $inner = $childRenderer->renderNodes($node->children());

        if (null === $kind) {
            $separator = $childRenderer->getInnerSeparator();

            return new HtmlElement('blockquote', ['class' => 'guide-quote'], $separator.$inner.$separator);
        }

        $title = new HtmlElement('p', ['class' => 'guide-callout-title'], htmlspecialchars($this->translator->trans('guideCallout'.ucfirst(strtolower($kind)))));
        $body = new HtmlElement('div', ['class' => 'guide-callout-body'], $inner);

        return new HtmlElement('div', ['class' => 'alert alert-'.self::TONES[$kind].' guide-callout', 'role' => 'note'], $title.$body);
    }

    private function detachMarker(BlockQuote $quote): ?string
    {
        $paragraph = $quote->firstChild();
        if (!$paragraph instanceof Paragraph) {
            return null;
        }
        $text = $paragraph->firstChild();
        if (!$text instanceof Text || 1 !== preg_match('/^\[!(NOTE|TIP|WARNING|IMPORTANT)\]\s*/', $text->getLiteral(), $match)) {
            return null;
        }

        $rest = ltrim(substr($text->getLiteral(), \strlen($match[0])));
        if ('' === $rest) {
            $text->detach();
            // Le marqueur était seul sur sa ligne : le retour à la ligne qui le suit part avec lui.
            $next = $paragraph->firstChild();
            if ($next instanceof Newline) {
                $next->detach();
            }
            if (null === $paragraph->firstChild()) {
                $paragraph->detach();
            }
        } else {
            $text->setLiteral($rest);
        }

        return $match[1];
    }
}
