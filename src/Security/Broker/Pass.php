<?php

namespace App\Security\Broker;

/** Un pass dont la signature, l'origine et l'expiration sont vérifiées. Le nonce reste à comparer à la session. */
final readonly class Pass
{
    public function __construct(
        public Identity $identity,
        public string $origin,
        public string $nonce,
    ) {
    }
}
