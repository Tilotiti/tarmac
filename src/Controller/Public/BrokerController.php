<?php

namespace App\Controller\Public;

use App\Controller\ExtendedController;
use App\Entity\Enum\IdentityProvider;
use App\Security\Broker\Identity;
use App\Security\Broker\Origins;
use App\Security\Broker\PassCodec;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Le côté broker : l'environnement qui détient OAUTH_BROKER_PRIVATE_KEY et les clients OAuth, la production.
 * Il mène un parcours OAuth ordinaire (state et PKCE dans sa propre session), ne connecte personne, et remet
 * l'identité à l'origine demandeuse dans un pass signé, placé dans le fragment de l'URL. Ailleurs, ces routes
 * répondent 404.
 */
#[Route('/connect/{provider}', host: 'www.%domain%', requirements: ['provider' => 'google|microsoft'])]
class BrokerController extends ExtendedController
{
    private const string TARGET = 'broker_target';
    /**
     * Le nonce de l'origine demandeuse, à recopier dans le pass. Jamais broker_nonce, la clé que
     * BrokerAuthenticator croit : sur la production, demandeur et broker partagent une session, et cette route lit
     * le nonce dans l'URL. L'écrire là laisserait n'importe qui fixer le nonce de la session d'un autre.
     */
    private const string ISSUE_NONCE = 'broker_issue_nonce';
    private const string PKCE_VERIFIER = 'broker_pkce_verifier';

    public function __construct(
        private readonly PassCodec $codec,
        private readonly Origins $origins,
        private readonly ClientRegistry $clients,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/broker', name: 'public_broker_start', methods: ['GET'])]
    public function start(
        IdentityProvider $provider,
        Request $request,
        #[MapQueryParameter] string $target = '',
        #[MapQueryParameter] string $nonce = '',
    ): RedirectResponse {
        if (!$this->codec->isBroker() || !$this->origins->isAllowed($target) || 1 !== preg_match('/^[0-9a-f]{32}$/D', $nonce)) {
            throw $this->createNotFoundException();
        }
        $session = $request->getSession();
        $session->set(self::TARGET, $target);
        $session->set(self::ISSUE_NONCE, $nonce);
        $verifier = bin2hex(random_bytes(32));
        $session->set(self::PKCE_VERIFIER, $verifier);

        return $this->clients->getClient($provider->value)->redirect(['openid', 'profile', 'email'], [
            'code_challenge' => sodium_bin2base64(hash('sha256', $verifier, true), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING),
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ]);
    }

    /**
     * Le retour du fournisseur, à l'adresse que sa console déclare. Le client KnpU vérifie le state. Toute erreur
     * du fournisseur ou de sa réponse renvoie la personne avec error=provider.
     */
    #[Route('/check', name: 'public_broker_check', methods: ['GET'])]
    public function check(IdentityProvider $provider, Request $request): RedirectResponse
    {
        if (!$this->codec->isBroker()) {
            throw $this->createNotFoundException();
        }
        $session = $request->getSession();
        $target = $session->remove(self::TARGET);
        $verifier = $session->remove(self::PKCE_VERIFIER);
        $nonce = $session->remove(self::ISSUE_NONCE);
        if (!\is_string($target) || !\is_string($verifier) || !\is_string($nonce) || !$this->origins->isAllowed($target)) {
            throw $this->createNotFoundException();
        }

        $client = $this->clients->getClient($provider->value);
        $client->getOAuth2Provider()->setPkceCode($verifier);
        try {
            $claims = $client->fetchUser()->toArray();
            $identity = match ($provider) {
                IdentityProvider::Google => Identity::fromGoogle($claims),
                IdentityProvider::Microsoft => Identity::fromMicrosoft($claims),
            };
        } catch (\Throwable $exception) {
            // State invalide, code refusé, jeton illisible, réponse sans id_token : la personne repart, l'erreur reste au journal
            $this->logger->warning('Broker: {provider} identity refused.', ['provider' => $provider->value, 'exception' => $exception]);

            return new RedirectResponse($target.'/connect/consume?error=provider');
        }

        // Le pass porte l'identité en clair : dans le fragment, que le navigateur n'envoie jamais. Aucune ligne de
        // requête, aucun journal, aucun Referer ne le lit. La page d'arrivée le poste (ConnectController::consume()).
        return new RedirectResponse($target.'/connect/consume#'.http_build_query(['pass' => $this->codec->issue($identity, $target, $nonce)]));
    }
}
