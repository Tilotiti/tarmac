<?php

namespace App\Service\Guide;

/** Une page rendue : son HTML et ses titres h2 et h3, qui forment le sommaire. */
final readonly class RenderedPage
{
    /** @param list<array{level: int, id: string, text: string}> $toc */
    public function __construct(
        public string $html,
        public array $toc,
    ) {
    }
}
