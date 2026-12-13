<?php

namespace App\Security\Broker;

use App\Entity\Enum\IdentityProvider;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Le départ d'une connexion par Google ou Microsoft, sur n'importe quel environnement : un nonce neuf en session,
 * puis le navigateur part vers le broker. Le pass revient avec ce nonce : sans lui, la session ne l'accepte pas.
 */
final readonly class Starter
{
    public const string NONCE = 'broker_nonce';
    /** login (la page de connexion), invitation (le formulaire d'inscription), link (le profil). */
    public const string MODE = 'broker_mode';
    /** Le jeton de l'invitation qui peut créer un compte : seul le POST de la page d'invitation l'écrit. */
    public const string INVITATION = 'broker_invitation';
    /** Le ?invitation= de la page de connexion : la connexion revient à l'acceptation, et ne crée rien. */
    public const string RETURN_INVITATION = 'broker_return_invitation';

    public function __construct(
        #[Autowire(env: 'default::OAUTH_BROKER_URL')]
        private ?string $brokerUrl,
    ) {
    }

    /** @param 'login'|'invitation'|'link' $mode */
    public function start(Request $request, IdentityProvider $provider, string $mode = 'login'): RedirectResponse
    {
        $nonce = bin2hex(random_bytes(16));
        $session = $request->getSession();
        $session->set(self::NONCE, $nonce);
        $session->set(self::MODE, $mode);

        return new RedirectResponse(\sprintf('%s/connect/%s/broker?%s', rtrim((string) $this->brokerUrl, '/'), $provider->value, http_build_query([
            'target' => Origins::of($request),
            'nonce' => $nonce,
        ])));
    }
}
