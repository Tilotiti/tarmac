<?php

namespace App\Security;

use App\Repository\InvitationRepository;
use App\Security\Broker\InvalidPassException;
use App\Security\Broker\Origins;
use App\Security\Broker\PassCodec;
use App\Security\Broker\Starter;
use App\Service\InvitationService;
use App\Service\SubdomainService;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * La connexion par un pass du broker, postée par la page /connect/consume. Le pass prouve l'identité ; le nonce de
 * la session prouve que ce navigateur a demandé cette connexion. Le nonce sort de la session avant tout contrôle :
 * un pass ne sert qu'une fois. Le mode « link » (le profil) passe par ConnectController, sans connexion.
 */
final class BrokerAuthenticator extends AbstractAuthenticator
{
    private const string MODE = '_broker_mode';
    private const string RETURN_INVITATION = '_broker_return_invitation';
    private const string INVITATION = '_broker_invitation';

    public function __construct(
        private readonly PassCodec $codec,
        private readonly IdentityResolver $resolver,
        private readonly InvitationRepository $invitations,
        private readonly InvitationService $invitationService,
        private readonly LoginRedirect $loginRedirect,
        private readonly SubdomainService $subdomainService,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function supports(Request $request): bool
    {
        return $request->isMethod('POST')
            && 'public_connect_consume' === $request->attributes->get('_route')
            && $request->hasSession()
            && \in_array($request->getSession()->get(Starter::MODE), ['login', 'invitation'], true);
    }

    public function authenticate(Request $request): Passport
    {
        $session = $request->getSession();
        $nonce = $session->remove(Starter::NONCE);
        $mode = $session->remove(Starter::MODE);
        $invitationToken = $session->remove(Starter::INVITATION);
        $request->attributes->set(self::MODE, $mode);
        $request->attributes->set(self::RETURN_INVITATION, $session->remove(Starter::RETURN_INVITATION));

        // « Se connecter comme » : un pass ne remplace pas la session d'un administrateur qui emprunte un compte
        if ($this->security->isGranted('IS_IMPERSONATOR')) {
            throw new CustomUserMessageAuthenticationException('socialLoginFailed');
        }

        try {
            $pass = $this->codec->verify($request->request->getString('pass'), Origins::of($request));
        } catch (InvalidPassException) {
            throw new CustomUserMessageAuthenticationException('socialPassExpired');
        }
        if (!\is_string($nonce) || !hash_equals($nonce, $pass->nonce)) {
            throw new CustomUserMessageAuthenticationException('socialPassExpired');
        }

        $invitation = null;
        if ('invitation' === $mode && \is_string($invitationToken)) {
            $invitation = $this->invitations->findValidByToken($invitationToken);
            $request->attributes->set(self::INVITATION, $invitation);
        }
        $user = $this->resolver->resolve($pass->identity, $invitation);

        return new SelfValidatingPassport(new UserBadge($user->getUserIdentifier(), static fn () => $user), [new RememberMeBadge()]);
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        $invitation = $request->attributes->get(self::INVITATION);
        if ('invitation' === $request->attributes->get(self::MODE) && null !== $invitation) {
            $club = $invitation->getClub();
            try {
                $this->invitationService->acceptInvitation($token->getUser(), $invitation);
            } catch (\RuntimeException $exception) {
                // Invitation prise par un autre compte ou expirée : le membre reste connecté, sur la liste de ses clubs
                $this->flash($request, 'warning', $exception->getMessage());

                return new RedirectResponse($this->urlGenerator->generate('public_clubs', [], UrlGeneratorInterface::ABSOLUTE_URL));
            }
            $this->flash($request, 'success', $this->translator->trans('invitationAccepted', ['clubName' => $club->getName()]));

            return new RedirectResponse($this->subdomainService->generateClubUrl($club->getSubdomain()));
        }

        $returnInvitation = $request->attributes->get(self::RETURN_INVITATION);

        return $this->loginRedirect->after($request, $firewallName, \is_string($returnInvitation) && ctype_xdigit($returnInvitation) ? $returnInvitation : null);
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        $message = match (true) {
            $exception instanceof CustomUserMessageAuthenticationException, $exception instanceof CustomUserMessageAccountStatusException => $exception->getMessageKey(),
            default => 'socialLoginFailed',
        };
        $this->flash($request, 'danger', $message);

        $invitation = $request->attributes->get(self::INVITATION);
        if ('invitation' === $request->attributes->get(self::MODE) && null !== $invitation) {
            return new RedirectResponse($this->urlGenerator->generate('public_invitation_accept', ['token' => $invitation->getToken()], UrlGeneratorInterface::ABSOLUTE_URL));
        }

        return new RedirectResponse($this->urlGenerator->generate('public_login', [], UrlGeneratorInterface::ABSOLUTE_URL));
    }

    private function flash(Request $request, string $type, string $message): void
    {
        $session = $request->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($type, $message);
        }
    }
}
