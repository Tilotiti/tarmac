<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

/**
 * La page d'arrivée après une connexion, la même pour le mot de passe et pour Google ou Microsoft :
 * l'invitation en attente, sinon la page demandée, sinon le club de l'hôte, sinon la liste des clubs.
 */
final class LoginRedirect
{
    use TargetPathTrait;

    public function __construct(private readonly UrlGeneratorInterface $urlGenerator)
    {
    }

    public function after(Request $request, string $firewallName, ?string $invitationToken = null): RedirectResponse
    {
        // Connexion depuis une invitation : on revient sur la page d'acceptation, qui crée l'adhésion
        if (null !== $invitationToken) {
            return new RedirectResponse($this->urlGenerator->generate('public_invitation_accept', ['token' => $invitationToken], UrlGeneratorInterface::ABSOLUTE_URL));
        }

        if ($targetPath = $this->getTargetPath($request->getSession(), $firewallName)) {
            return new RedirectResponse($targetPath);
        }

        // Sur le sous-domaine d'un club, on arrive sur son tableau de bord
        $host = $request->getHost();
        if (!str_starts_with($host, 'www.')) {
            return new RedirectResponse($request->getScheme().'://'.$host.'/');
        }

        return new RedirectResponse($this->urlGenerator->generate('public_clubs', [], UrlGeneratorInterface::ABSOLUTE_URL));
    }
}
