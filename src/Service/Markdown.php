<?php

namespace App\Service;

use League\CommonMark\GithubFlavoredMarkdownConverter;

/**
 * Rend le Markdown des fichiers du dépôt (nouveautés). Le HTML brut passe :
 * le texte vient du dépôt et passe en relecture, jamais d'un visiteur.
 */
class Markdown
{
    private GithubFlavoredMarkdownConverter $converter;

    public function __construct()
    {
        $this->converter = new GithubFlavoredMarkdownConverter(['allow_unsafe_links' => false]);
    }

    public function render(string $markdown): string
    {
        return $this->converter->convert($markdown)->getContent();
    }
}
