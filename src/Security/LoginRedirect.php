<?php

namespace App\Security;

use App\Entity\User;
use App\Service\SubdomainService;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

/**
 * La page d'arrivée après une connexion, la même pour le mot de passe et pour Google ou Microsoft :
 * l'invitation en attente, sinon la page demandée, sinon le club de l'hôte, sinon les clubs du membre.
 */
final class LoginRedirect
{
    use TargetPathTrait;

    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly SubdomainService $subdomainService,
    ) {
    }

    public function after(Request $request, User $user, string $firewallName, ?string $invitationToken = null): RedirectResponse
    {
        // Connexion depuis une invitation : on revient sur la page d'acceptation, qui crée l'adhésion
        if (null !== $invitationToken) {
            return new RedirectResponse($this->urlGenerator->generate('public_invitation_accept', ['token' => $invitationToken], UrlGeneratorInterface::ABSOLUTE_URL));
        }

        // « Mes clubs » en page demandée (favori, session expirée) suit la règle d'arrivée ci-dessous
        $targetPath = $this->getTargetPath($request->getSession(), $firewallName);
        if ($targetPath && $targetPath !== $this->myClubsUrl()) {
            return new RedirectResponse($targetPath);
        }

        // Sur le sous-domaine d'un club, on arrive sur son tableau de bord
        $host = $request->getHost();
        if (!str_starts_with($host, 'www.')) {
            return new RedirectResponse($request->getScheme().'://'.$host.'/');
        }

        return $this->toClubs($user);
    }

    /**
     * Un membre d'un seul club y va tout droit. La page « Mes clubs » reste ouverte à tous par le menu.
     * L'administrateur de Tarmac arrive toujours sur la page.
     */
    public function toClubs(User $user): RedirectResponse
    {
        $clubs = array_values(array_filter($user->getClubs(), static fn ($club) => $club->isActive()));

        if (1 === \count($clubs) && !$user->isAdmin()) {
            return new RedirectResponse($this->subdomainService->generateClubUrl($clubs[0]->getSubdomain()));
        }

        return new RedirectResponse($this->myClubsUrl());
    }

    private function myClubsUrl(): string
    {
        return $this->urlGenerator->generate('public_clubs', [], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
