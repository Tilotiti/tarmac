<?php

namespace App\Service\Guide;

use League\CommonMark\Extension\FrontMatter\Data\SymfonyYamlFrontMatterParser;
use League\CommonMark\Extension\FrontMatter\Exception\InvalidFrontMatterException;
use League\CommonMark\Extension\FrontMatter\FrontMatterParser;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Lit le guide de docs/guide : un dossier avec un index.md est une catégorie, tout autre .md est une page.
 * L'arbre va dans cache.system (vidé à chaque déploiement) ; en debug, il relit les fichiers à chaque requête.
 * Règles d'écriture : docs/guide/README.md.
 */
class Folder
{
    private const DEFAULT_ORDER = 100;

    private readonly FrontMatterParser $frontMatter;

    private ?Page $tree = null;

    public function __construct(
        private readonly string $directory,
        private readonly CacheInterface $cache,
        private readonly bool $debug,
    ) {
        $this->frontMatter = new FrontMatterParser(new SymfonyYamlFrontMatterParser());
    }

    public function directory(): string
    {
        return $this->directory;
    }

    public function tree(): Page
    {
        if (null !== $this->tree) {
            return $this->tree;
        }

        return $this->tree = $this->debug
            ? $this->build()
            : $this->cache->get('guide_tree_'.md5($this->directory), fn (): Page => $this->build());
    }

    /** La page qu'un chemin d'adresse désigne, par ses slugs ; '' est l'accueil. */
    public function find(string $urlPath): ?Page
    {
        $page = $this->tree();
        foreach ('' === $urlPath ? [] : explode('/', trim($urlPath, '/')) as $slug) {
            $page = array_find($page->children, static fn (Page $child): bool => $child->slug === $slug);
            if (null === $page) {
                return null;
            }
        }

        return $page;
    }

    /** La page qu'un chemin de fichier désigne (sans « .md ») ; '' est l'accueil. */
    public function findById(string $id): ?Page
    {
        $root = $this->tree();

        return '' === $id ? $root : array_find($root->all(), static fn (Page $page): bool => $page->id === $id);
    }

    /**
     * Le fichier d'une capture, par son chemin sous docs/guide (« entretien/images/taches-1.webp »), ou null.
     * Seul un WebP d'un dossier images/ passe : ni « .. », ni Markdown, ni autre fichier.
     */
    public function image(string $path): ?string
    {
        if (1 !== preg_match('#^([a-z0-9-]+/)*images/[a-z0-9-]+\.webp$#', $path)) {
            return null;
        }
        $file = $this->directory.'/'.$path;

        return is_file($file) ? $file : null;
    }

    /**
     * Les ancêtres d'une page, accueil exclu, puis la page elle-même.
     *
     * @return list<Page>
     */
    public function breadcrumb(Page $page): array
    {
        $trail = [];
        $id = '';
        foreach ('' === $page->id ? [] : explode('/', $page->id) as $segment) {
            $id = '' === $id ? $segment : $id.'/'.$segment;
            if (null !== $ancestor = $this->findById($id)) {
                $trail[] = $ancestor;
            }
        }

        return $trail;
    }

    /** Le corps Markdown d'une page, sans son en-tête. */
    public function content(Page $page): string
    {
        return $this->frontMatter->parse((string) file_get_contents($page->file))->getContent();
    }

    private function build(): Page
    {
        if (!is_file($this->directory.'/index.md')) {
            throw new \RuntimeException(sprintf('Le guide n\'a pas de %s/index.md.', $this->directory));
        }

        $tree = $this->buildCategory($this->directory, '', '');
        // Un slug répété ferait de deux pages une seule adresse : la seconde deviendrait introuvable.
        $seen = [];
        foreach ($tree->all() as $page) {
            if (isset($seen[$page->urlPath])) {
                throw new \RuntimeException(sprintf('Deux pages du guide répondent à /guide/%s : %s et %s.', $page->urlPath, $seen[$page->urlPath], $page->id));
            }
            $seen[$page->urlPath] = $page->id;
        }

        return $tree;
    }

    private function buildCategory(string $directory, string $id, string $parentUrlPath): Page
    {
        $file = $directory.'/index.md';
        $front = $this->readFrontMatter($file);
        $slug = '' === $id ? '' : self::string($front, 'slug') ?? basename($directory);
        $urlPath = ltrim($parentUrlPath.'/'.$slug, '/');

        $children = [];
        foreach (scandir($directory) ?: [] as $entry) {
            if ('.' === $entry[0] || 'index.md' === $entry || 'images' === $entry || ('' === $id && 'README.md' === $entry)) {
                continue;
            }
            $path = $directory.'/'.$entry;
            $childId = '' === $id ? $entry : $id.'/'.$entry;
            if (is_dir($path)) {
                if (is_file($path.'/index.md')) {
                    $children[] = $this->buildCategory($path, $childId, $urlPath);
                }
            } elseif (str_ends_with($entry, '.md')) {
                $children[] = $this->buildPage($path, substr($childId, 0, -3), $urlPath);
            }
        }
        usort($children, static fn (Page $a, Page $b): int => [$a->order, $a->title] <=> [$b->order, $b->title]);

        return $this->page($id, $slug, $urlPath, $file, $front, true, $children);
    }

    private function buildPage(string $file, string $id, string $parentUrlPath): Page
    {
        $front = $this->readFrontMatter($file);
        $slug = self::string($front, 'slug') ?? basename($file, '.md');

        return $this->page($id, $slug, ltrim($parentUrlPath.'/'.$slug, '/'), $file, $front, false, []);
    }

    /**
     * @param array<mixed> $front
     * @param list<Page>   $children
     */
    private function page(string $id, string $slug, string $urlPath, string $file, array $front, bool $category, array $children): Page
    {
        return new Page(
            id: $id,
            title: self::string($front, 'title') ?? throw new \RuntimeException(sprintf('« title » manque dans l\'en-tête de %s.', $file)),
            slug: $slug,
            urlPath: $urlPath,
            order: \is_scalar($front['order'] ?? null) ? (int) $front['order'] : self::DEFAULT_ORDER,
            description: self::string($front, 'description'),
            category: $category,
            file: $file,
            children: $children,
            routes: self::routes($front, $file),
            verified: self::verified($front, $file),
        );
    }

    /**
     * @param array<mixed> $front
     *
     * @return list<string>
     */
    private static function routes(array $front, string $file): array
    {
        $routes = $front['routes'] ?? [];
        if (!\is_array($routes) || !array_is_list($routes)) {
            throw new \RuntimeException(sprintf('« routes » doit être une liste de noms de route dans %s.', $file));
        }

        return array_map(static fn (mixed $route): string => \is_string($route) ? $route : throw new \RuntimeException(sprintf('« routes » doit être une liste de noms de route dans %s.', $file)), $routes);
    }

    /**
     * La date où app:guide:screenshot a pris les captures de la page. YAML lit une date sans guillemets comme un timestamp.
     *
     * @param array<mixed> $front
     */
    private static function verified(array $front, string $file): ?\DateTimeImmutable
    {
        $value = $front['verified'] ?? null;

        return match (true) {
            null === $value => null,
            \is_int($value) => new \DateTimeImmutable('@'.$value),
            \is_string($value) && false !== \DateTimeImmutable::createFromFormat('!Y-m-d', $value) => \DateTimeImmutable::createFromFormat('!Y-m-d', $value),
            default => throw new \RuntimeException(sprintf('« verified » doit être une date (AAAA-MM-JJ) dans %s.', $file)),
        };
    }

    /** @return array<mixed> */
    private function readFrontMatter(string $file): array
    {
        try {
            $front = $this->frontMatter->parse((string) file_get_contents($file))->getFrontMatter();
        } catch (InvalidFrontMatterException $exception) {
            throw new \RuntimeException(sprintf('En-tête illisible dans %s : %s', $file, $exception->getMessage()), 0, $exception);
        }

        return \is_array($front) ? $front : [];
    }

    /** @param array<mixed> $front */
    private static function string(array $front, string $key): ?string
    {
        $value = \is_scalar($front[$key] ?? null) ? trim((string) $front[$key]) : '';

        return '' === $value ? null : $value;
    }
}
