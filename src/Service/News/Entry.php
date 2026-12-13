<?php

namespace App\Service\News;

/**
 * Une entrée de docs/news : une ligne (un fichier .yaml, $text) ou un article (un dossier, $title).
 */
final readonly class Entry
{
    public function __construct(
        public string $name,
        public \DateTimeImmutable $date,
        public bool $public,
        public bool $article,
        public ?string $title = null,
        public ?string $text = null,
        public ?string $summary = null,
        public ?string $guide = null,
        public ?string $cover = null,
        public ?string $body = null,
    ) {
    }
}
