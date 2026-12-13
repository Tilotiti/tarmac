<?php

namespace App\Service\Guide\Markdown;

use App\Service\Guide\Page;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Réécrit le chemin relatif d'une image (images/x.webp à côté de la page) vers public_guide_image. L'adresse porte
 * une empreinte du fichier : une nouvelle capture prend une nouvelle adresse.
 */
final readonly class ImageListener
{
    public function __construct(
        private UrlGeneratorInterface $urls,
        private Page $page,
        private string $root,
    ) {
    }

    public function __invoke(DocumentParsedEvent $event): void
    {
        // L'index.md d'une catégorie vit dans le dossier de son id ; une page vit à côté des fichiers de son parent.
        $directory = $this->page->category ? $this->page->id : \dirname($this->page->id);
        foreach ($event->getDocument()->iterator() as $node) {
            if (!$node instanceof Image) {
                continue;
            }
            $url = $node->getUrl();
            if ('' === $url || str_starts_with($url, '/') || str_starts_with($url, '#') || 1 === preg_match('#^[a-z][a-z0-9+.\-]*:#i', $url)) {
                continue;
            }
            $relative = self::normalize($directory.'/'.$url);
            $file = $this->root.'/'.$relative;
            $hash = is_file($file) ? substr((string) hash_file('xxh128', $file), 0, 12) : null;
            $node->setUrl($this->urls->generate('public_guide_image', ['path' => $relative, 'v' => $hash]));
            // Une capture de téléphone, plus haute que large, s'affiche à la largeur d'un téléphone.
            $size = @getimagesize($file);
            if (false !== $size && $size[1] > $size[0]) {
                $node->data->append('attributes/class', 'guide-img-portrait');
            }
        }
    }

    public static function normalize(string $path): string
    {
        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ('' === $segment || '.' === $segment) {
                continue;
            }
            if ('..' === $segment) {
                array_pop($segments);
                continue;
            }
            $segments[] = $segment;
        }

        return implode('/', $segments);
    }
}
