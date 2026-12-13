<?php

namespace App\Service\Guide;

/**
 * Une page du guide : une catégorie (l'index.md d'un dossier) ou une page simple (tout autre .md).
 * L'id est le chemin sous docs/guide, sans « .md » ; le slug (donc urlPath) peut différer du nom de fichier.
 */
final readonly class Page
{
    /**
     * @param list<Page>   $children
     * @param list<string> $routes   les écrans que la page explique, par nom de route (RouteCoverageTest)
     */
    public function __construct(
        public string $id,
        public string $title,
        public string $slug,
        public string $urlPath,
        public int $order,
        public ?string $description,
        public bool $category,
        public string $file,
        public array $children = [],
        public array $routes = [],
        public ?\DateTimeImmutable $verified = null,
    ) {
    }

    /**
     * Les pages sous celle-ci qui ne sont pas des catégories, dans l'ordre du guide.
     *
     * @return list<Page>
     */
    public function pages(): array
    {
        return array_values(array_filter($this->all(), static fn (self $page): bool => !$page->category));
    }

    /**
     * Toutes les pages sous celle-ci, catégories comprises, dans l'ordre du guide.
     *
     * @return list<Page>
     */
    public function all(): array
    {
        $pages = [];
        foreach ($this->children as $child) {
            $pages[] = $child;
            array_push($pages, ...$child->all());
        }

        return $pages;
    }
}
