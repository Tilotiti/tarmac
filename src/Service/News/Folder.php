<?php

namespace App\Service\News;

use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Lit les nouveautés de docs/news (règles d'écriture : docs/news/README.md).
 */
class Folder
{
    private const NAME = '/^(\d{4}-\d{2}-\d{2})-[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /** @var list<Entry>|null */
    private ?array $entries = null;

    public function __construct(
        private readonly string $directory,
        private readonly CacheInterface $cache,
        private readonly bool $debug,
    ) {
    }

    /**
     * Les entrées publiques, la plus récente d'abord.
     *
     * @return list<Entry>
     */
    public function all(): array
    {
        return array_values(array_filter($this->entries(), fn (Entry $entry) => $entry->public));
    }

    public function article(string $name): ?Entry
    {
        foreach ($this->all() as $entry) {
            if ($entry->name === $name && $entry->article) {
                return $entry;
            }
        }

        return null;
    }

    public function latestArticleDate(): ?\DateTimeImmutable
    {
        foreach ($this->all() as $entry) {
            if ($entry->article) {
                return $entry->date;
            }
        }

        return null;
    }

    /**
     * Toutes les entrées, internes comprises.
     *
     * @return list<Entry>
     */
    public function entries(): array
    {
        if (null !== $this->entries) {
            return $this->entries;
        }

        if ($this->debug) {
            return $this->entries = $this->read();
        }

        return $this->entries = $this->cache->get('news_'.md5($this->directory), fn () => $this->read());
    }

    /**
     * @return list<Entry>
     */
    private function read(): array
    {
        $entries = [];

        foreach (scandir($this->directory) ?: [] as $file) {
            $path = $this->directory.'/'.$file;

            if (str_starts_with($file, '.') || 'README.md' === $file) {
                continue;
            }

            if (is_dir($path)) {
                $entries[] = $this->entry($file, $path.'/entry.yaml', $path.'/article.md');
            } elseif (str_ends_with($file, '.yaml')) {
                $entries[] = $this->entry(substr($file, 0, -5), $path, null);
            } else {
                throw new \InvalidArgumentException(sprintf('Fichier inattendu dans docs/news : %s.', $file));
            }
        }

        usort($entries, fn (Entry $a, Entry $b) => [$b->date, $b->name] <=> [$a->date, $a->name]);

        return $entries;
    }

    private function entry(string $name, string $yaml, ?string $markdown): Entry
    {
        if (!preg_match(self::NAME, $name, $match)) {
            throw new \InvalidArgumentException(sprintf('Nom de nouveauté invalide : %s (attendu : AAAA-MM-JJ-slug).', $name));
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $match[1]);
        if (false === $date || $date->format('Y-m-d') !== $match[1]) {
            throw new \InvalidArgumentException(sprintf('Date invalide dans le nom : %s.', $name));
        }

        if (!is_file($yaml)) {
            throw new \InvalidArgumentException(sprintf('Fichier manquant : %s.', $yaml));
        }

        $data = Yaml::parseFile($yaml);
        $scope = $data['scope'] ?? null;
        if (!\in_array($scope, ['public', 'internal'], true)) {
            throw new \InvalidArgumentException(sprintf('%s : scope doit valoir public ou internal.', $name));
        }

        $article = null !== $markdown;
        $label = $article ? ($data['title'] ?? null) : ($data['text'] ?? null);
        if (!\is_string($label) || '' === trim($label)) {
            throw new \InvalidArgumentException(sprintf('%s : %s manquant.', $name, $article ? 'title' : 'text'));
        }

        if ($article && 'internal' === $scope) {
            throw new \InvalidArgumentException(sprintf('%s : une entrée interne est un fichier, jamais un dossier.', $name));
        }

        if ($article && (!\is_string($data['summary'] ?? null) || !is_file($markdown))) {
            throw new \InvalidArgumentException(sprintf('%s : un article porte summary et article.md.', $name));
        }

        return new Entry(
            name: $name,
            date: $date,
            public: 'public' === $scope,
            article: $article,
            title: $article ? trim($label) : null,
            text: $article ? null : trim($label),
            summary: $article ? trim($data['summary']) : null,
            guide: $data['guide'] ?? null,
            cover: $data['cover'] ?? null,
            body: $article ? file_get_contents($markdown) : null,
        );
    }
}
