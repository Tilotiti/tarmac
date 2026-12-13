<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Authenticator\AbstractLoginFormAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

class FormLoginAuthenticator extends AbstractLoginFormAuthenticator
{
    public const LOGIN_ROUTE = 'public_login';

    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        private LoginRedirect $loginRedirect,
    ) {
    }

    public function supports(Request $request): bool
    {
        // This authenticator supports POST requests to the login route
        return $request->isMethod('POST') 
            && $request->attributes->get('_route') === self::LOGIN_ROUTE;
    }

    public function authenticate(Request $request): Passport
    {
        $email = mb_strtolower($request->getPayload()->getString('_username'));

        $request->getSession()->set(SecurityRequestAttributes::LAST_USERNAME, $email);

        return new Passport(
            new UserBadge($email),
            new PasswordCredentials($request->getPayload()->getString('_password')),
            [
                new CsrfTokenBadge('authenticate', $request->getPayload()->getString('_csrf_token')),
                new RememberMeBadge(),
            ]
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return $this->loginRedirect->after($request, $token->getUser(), $firewallName, $this->getInvitationToken($request));
    }

    protected function getLoginUrl(Request $request): string
    {
        // Conserve l'invitation après un mot de passe erroné
        $parameters = array_filter(['invitation' => $this->getInvitationToken($request)]);

        return $this->urlGenerator->generate(self::LOGIN_ROUTE, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
    }

    private function getInvitationToken(Request $request): ?string
    {
        $token = $request->query->getString('invitation');

        return ctype_xdigit($token) ? $token : null;
    }
}
