<?php

namespace App\Security\Broker;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;

/**
 * Les origines que le broker sert : la production elle-même, le poste local derrière le proxy Symfony
 * (www.tarmac.wip), et tout serveur local en localhost ou *.localhost, sur n'importe quel port.
 * Un pass pour une origine locale ne vaut que sur un poste qui porte la clé publique.
 */
final readonly class Origins
{
    private const string LOCALHOST = '#^https?://([a-z0-9-]+\.)*localhost(:\d{1,5})?$#D';

    public function __construct(
        #[Autowire('%domain%')]
        private string $domain,
    ) {
    }

    public function isAllowed(string $origin): bool
    {
        return \in_array($origin, ['https://www.'.$this->domain, 'https://www.tarmac.wip'], true)
            || 1 === preg_match(self::LOCALHOST, $origin);
    }

    /** L'origine de la requête : schéma, hôte, et port quand il n'est pas celui du schéma. */
    public static function of(Request $request): string
    {
        return $request->getSchemeAndHttpHost();
    }
}
